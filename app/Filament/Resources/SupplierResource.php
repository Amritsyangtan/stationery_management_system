<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Filament\Support\UI;
use App\Models\Supplier;
use App\Services\Payment\PaymentService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-truck';

    protected static ?string $navigationLabel = 'Supplier';

    protected static string|\UnitEnum|null $navigationGroup = 'ग्राहक / Supplier';

    protected static ?string $modelLabel = 'Supplier';

    protected static ?string $pluralModelLabel = 'Suppliers';

    protected static ?int $navigationSort = 31;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label('Supplier नाम')->required()->maxLength(150),
            TextInput::make('contact_person')->label('सम्पर्क व्यक्ति')->maxLength(100),
            TextInput::make('phone')->label('फोन')->tel()->maxLength(20),
            TextInput::make('email')->label('Email')->email(),
            TextInput::make('address')->label('ठेगाना'),
            TextInput::make('pan_vat')->label('PAN / VAT नं.')->maxLength(20),
            TextInput::make('opening_balance')->label('सुरुको बाँकी (हामीले तिर्नुपर्ने)')->numeric()->default(0)
                ->disabled(fn (?Supplier $record) => (bool) $record?->opening_posted)->dehydrated(fn (?Supplier $record) => ! $record?->opening_posted)
                ->helperText('Advance दिएको भए ऋणात्मक (−)'),
            Toggle::make('is_active')->label('सक्रिय')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->label('Code')->searchable()->toggleable(),
                TextColumn::make('name')->label('नाम')->searchable(['name', 'phone', 'pan_vat'])->sortable()->description(fn (Supplier $record) => $record->contact_person),
                TextColumn::make('phone')->label('फोन'),
                TextColumn::make('pan_vat')->label('PAN/VAT')->toggleable(),
                TextColumn::make('current_balance')->label('तिर्न बाँकी')->alignEnd()->sortable()->weight('bold')
                    ->formatStateUsing(fn ($state) => Money::format($state, false, false))
                    ->color(fn ($state) => Money::cmp($state, 0) > 0 ? 'danger' : 'success'),
            ])
            ->filters([
                Filter::make('has_due')->label('बाँकी भएका मात्र')->query(fn (Builder $query) => $query->where('current_balance', '>', 0)),
                TernaryFilter::make('is_active')->label('सक्रिय'),
            ])
            ->recordActions([
                Action::make('pay')->label('भुक्तानी')->icon('heroicon-o-banknotes')->color('warning')
                    ->visible(fn () => UI::can('supplier_payment.create'))
                    ->fillForm(fn (Supplier $record) => ['amount' => max(0, (float) $record->current_balance), 'method' => 'cash', 'payment_date' => today()->toDateString()])
                    ->modalHeading(fn (Supplier $s) => "भुक्तानी — {$s->name} (बाँकी " . Money::format($s->current_balance) . ')')
                    ->schema([
                        TextInput::make('amount')->label('रकम')->numeric()->required()->minValue(0.01),
                        Select::make('method')->label('माध्यम')->options(UI::methods())->default('cash')->required(),
                        UI::datePicker('payment_date')->required()->maxDate(now()),
                        TextInput::make('reference')->label('Reference'),
                        TextInput::make('notes')->label('कैफियत'),
                    ])
                    ->action(fn (Supplier $s, array $data) => UI::run(fn () => app(PaymentService::class)->paySupplier($s, $data['amount'], $data['method'], $data['payment_date'], $data['reference'] ?? null, $data['notes'] ?? null, auth()->user()), 'भुक्तानी record भयो')),
                Action::make('ledger')->label('खाता')->icon('heroicon-o-book-open')->color('gray')
                    ->visible(fn () => UI::can('report.party'))
                    ->url(fn (Supplier $record) => \App\Filament\Pages\Reports::getUrl(['report' => 'supplier_ledger', 'supplier_id' => $record->id])),
                EditAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
