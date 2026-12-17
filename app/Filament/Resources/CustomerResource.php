<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Support\UI;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Services\Payment\PaymentService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-user-circle';

    protected static ?string $navigationLabel = 'ग्राहक / उधारो';

    protected static string|\UnitEnum|null $navigationGroup = 'ग्राहक / Supplier';

    protected static ?string $modelLabel = 'ग्राहक';

    protected static ?string $pluralModelLabel = 'ग्राहक (उधारो खाता)';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function groupCode(Get $get): ?string
    {
        return CustomerGroup::query()->find($get('customer_group_id'))?->code;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('ग्राहक विवरण')->columns(3)->columnSpanFull()->schema([
                Select::make('customer_group_id')->label('समूह')->required()->live()
                    ->options(CustomerGroup::query()->where('is_active', true)->get()->mapWithKeys(fn ($g) => [$g->id => $g->name_np ?: $g->name]))
                    ->default(fn () => CustomerGroup::query()->where('code', CustomerGroup::REGULAR)->value('id')),
                TextInput::make('name')->label(fn (Get $get) => self::groupCode($get) === CustomerGroup::SCHOOL ? 'विद्यालयको नाम' : 'नाम')->required()->maxLength(150),
                TextInput::make('name_np')->label('नाम (नेपाली)')->maxLength(150),
                TextInput::make('phone')->label('फोन')->tel()->maxLength(20),
                TextInput::make('email')->label('Email')->email()->maxLength(150),
                TextInput::make('address')->label('ठेगाना')->maxLength(255),
                TextInput::make('pan')->label('PAN नं.')->maxLength(20),
                Toggle::make('is_active')->label('सक्रिय')->default(true)->inline(false),
            ]),

            Section::make('विद्यालय / विद्यार्थी / शिक्षक विवरण')->columns(3)->columnSpanFull()
                ->visible(fn (Get $get) => in_array(self::groupCode($get), [CustomerGroup::STUDENT, CustomerGroup::TEACHER, CustomerGroup::SCHOOL], true))
                ->schema([
                    Select::make('school_id')->label('विद्यालय')
                        ->options(fn () => Customer::query()->whereHas('group', fn ($q) => $q->where('code', CustomerGroup::SCHOOL))->pluck('name', 'id'))
                        ->searchable()
                        ->visible(fn (Get $get) => in_array(self::groupCode($get), [CustomerGroup::STUDENT, CustomerGroup::TEACHER], true))
                        ->helperText('विद्यार्थीको खाता र विद्यालयको खाता छुट्टाछुट्टै रहन्छ'),
                    TextInput::make('class')->label('कक्षा')->maxLength(20)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::STUDENT),
                    TextInput::make('roll_no')->label('रोल नं.')->maxLength(20)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::STUDENT),
                    TextInput::make('guardian_name')->label('अभिभावकको नाम')->maxLength(100)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::STUDENT),
                    TextInput::make('guardian_phone')->label('अभिभावकको फोन')->maxLength(20)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::STUDENT),
                    TextInput::make('designation')->label('पद')->maxLength(50)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::TEACHER),
                    TextInput::make('contact_person')->label('सम्पर्क व्यक्ति')->maxLength(100)->visible(fn (Get $get) => self::groupCode($get) === CustomerGroup::SCHOOL),
                ]),

            Section::make('उधारो खाता')->columns(3)->columnSpanFull()->schema([
                TextInput::make('opening_balance')->label('सुरुको बाँकी (Opening)')->numeric()->default(0)
                    ->disabled(fn (?Customer $record) => (bool) $record?->opening_posted)->dehydrated(fn (?Customer $record) => ! $record?->opening_posted)
                    ->helperText('पहिलेदेखि लिनुपर्ने रकम। Advance भए ऋणात्मक (−) लेख्नुहोस्।'),
                TextInput::make('credit_limit')->label('उधारो सीमा (रु.)')->numeric()->minValue(0)
                    ->placeholder(fn (Get $get) => 'समूहको: ' . (CustomerGroup::query()->find($get('customer_group_id'))?->default_credit_limit ?? 0))
                    ->helperText('खाली = समूहको सीमा, ० = सीमा छैन'),
                Select::make('price_tier')->label('मूल्य')->placeholder('समूहअनुसार')
                    ->options(['retail' => 'खुद्रा (Retail)', 'wholesale' => 'थोक (Wholesale)']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['group', 'school']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->label('Code')->searchable()->toggleable(),
                TextColumn::make('name')->label('नाम')->searchable(['name', 'name_np', 'phone', 'code'])->sortable()
                    ->description(fn (Customer $r) => trim(($r->class ? "कक्षा {$r->class} " : '') . ($r->school?->name ?? ''))),
                TextColumn::make('group.name_np')->label('समूह')->badge()->color(fn (Customer $r) => match ($r->group?->code) {
                    CustomerGroup::STUDENT => 'info', CustomerGroup::TEACHER => 'warning', CustomerGroup::SCHOOL => 'success', default => 'gray',
                }),
                TextColumn::make('phone')->label('फोन')->searchable()->visibleFrom('md'),
                TextColumn::make('limit')->label('उधारो सीमा')->alignEnd()->visibleFrom('lg')
                    ->state(fn (Customer $r) => $r->effectiveCreditLimit() > 0 ? Money::format($r->effectiveCreditLimit(), false, false) : 'असीमित'),
                TextColumn::make('current_balance')->label('बाँकी')->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state) => Money::format($state, false, false))
                    ->color(fn (Customer $r) => Money::cmp($r->current_balance, 0) > 0 ? (($l = $r->effectiveCreditLimit()) > 0 && $r->current_balance > $l ? 'danger' : 'warning') : 'success')
                    ->weight('bold'),
                TextColumn::make('is_active')->label('Status')->badge()->formatStateUsing(fn ($state) => $state ? 'सक्रिय' : 'निष्क्रिय')->color(fn ($state) => $state ? 'success' : 'gray')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('customer_group_id')->label('समूह')->relationship('group', 'name_np')->preload(),
                SelectFilter::make('school_id')->label('विद्यालय')
                    ->options(fn () => Customer::query()->whereHas('group', fn ($q) => $q->where('code', CustomerGroup::SCHOOL))->pluck('name', 'id')),
                Filter::make('has_due')->label('बाँकी भएका मात्र')->query(fn (Builder $query) => $query->where('current_balance', '>', 0))->default(false),
                TernaryFilter::make('is_active')->label('सक्रिय'),
            ])
            ->recordActions([
                Action::make('collect')->label('असुली')->icon('heroicon-o-banknotes')->color('success')
                    ->visible(fn (Customer $r) => UI::can('customer_payment.create'))
                    ->fillForm(fn (Customer $record) => ['amount' => max(0, (float) $record->current_balance), 'method' => 'cash', 'payment_date' => today()->toDateString()])
                    ->modalHeading(fn (Customer $r) => "असुली — {$r->name} (बाँकी " . Money::format($r->current_balance) . ')')
                    ->schema([
                        TextInput::make('amount')->label('रकम')->numeric()->required()->minValue(0.01),
                        Select::make('method')->label('माध्यम')->options(UI::methods())->default('cash')->required(),
                        UI::datePicker('payment_date')->required()->maxDate(now()),
                        TextInput::make('reference')->label('Reference (Cheque/Txn नं.)'),
                        TextInput::make('notes')->label('कैफियत'),
                    ])
                    ->action(function (Customer $r, array $data, $livewire) {
                        $p = UI::run(fn () => app(PaymentService::class)->collect($r, $data['amount'], $data['method'], $data['payment_date'], $data['reference'] ?? null, $data['notes'] ?? null, auth()->user()), 'असुली सफल');
                        if ($p) {
                            $livewire->js("window.open('" . route('print.payment', [$p->id, 'thermal']) . "', '_blank')");
                        }
                    }),
                Action::make('statement')->label('खाता विवरण')->icon('heroicon-o-document-text')->color('gray')
                    ->schema([
                        DatePicker::make('from')->label('देखि')->default(now()->subMonths(3))->native(true)->required(),
                        DatePicker::make('to')->label('सम्म')->default(now())->native(true)->required(),
                    ])
                    ->action(fn (Customer $r, array $data, $livewire) => $livewire->js("window.open('" . route('print.statement', ['customer' => $r->id, 'from' => $data['from'], 'to' => $data['to']]) . "', '_blank')")),
                EditAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'name_np', 'phone', 'code'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
