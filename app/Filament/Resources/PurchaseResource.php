<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseResource\Pages;
use App\Filament\Support\UI;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Unit;
use App\Services\Purchase\PurchaseReturnService;
use App\Services\Purchase\PurchaseService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseResource extends Resource
{
    protected static ?string $model = Purchase::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-shopping-bag';

    protected static ?string $navigationLabel = 'खरिद';

    protected static string|\UnitEnum|null $navigationGroup = 'खरिद';

    protected static ?string $modelLabel = 'खरिद';

    protected static ?string $pluralModelLabel = 'खरिद (Purchase)';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $n = Purchase::query()->where('status', 'draft')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Confirm गर्न बाँकी Draft';
    }

    public static function form(Schema $schema): Schema
    {

        return $schema->components([
            Section::make('खरिद विवरण')->columns(4)->columnSpanFull()->schema([
                Select::make('supplier_id')->label('Supplier')->relationship('supplier', 'name', fn ($query) => $query->where('is_active', true))
                    ->searchable()->preload()->required()
                    ->createOptionForm([TextInput::make('name')->label('नाम')->required(), TextInput::make('phone')->label('फोन'), TextInput::make('pan_vat')->label('PAN/VAT')])
                    ->createOptionUsing(fn (array $data) => \App\Models\Supplier::query()->create($data + ['code' => app(\App\Services\Numbering\DocumentNumberService::class)->next('supplier')])->id),
                TextInput::make('supplier_invoice_no')->label('Supplier को Bill नं.')->maxLength(60),
                UI::datePicker('purchase_date', 'खरिद मिति')->required()->maxDate(now()),
                TextInput::make('notes')->label('कैफियत'),
            ]),

            Section::make('सामान')->columnSpanFull()->schema([
                Repeater::make('items')->label('')->relationship('items')->minItems(1)->defaultItems(1)->reorderable(false)
                    ->columns(7)->addActionLabel('अर्को सामान थप्ने')
                    ->schema([
                        Select::make('product_id')->label('सामान')->required()->searchable()->columnSpan(2)
                            ->getSearchResultsUsing(fn (string $search) => Product::query()->where('is_active', true)
                                ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('name_np', 'like', "%{$search}%")->orWhere('code', $search)
                                    ->orWhereHas('units', fn ($u) => $u->where('barcode', $search)))
                                ->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} ({$p->code})"]))
                            ->getOptionLabelUsing(fn ($value) => Product::withTrashed()->find($value)?->name)
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $pu = ProductUnit::query()->where('product_id', $state)->where('is_default_purchase', true)->first()
                                    ?? ProductUnit::query()->where('product_id', $state)->where('is_base', true)->first();
                                $set('unit_id', $pu?->unit_id);
                                $set('rate', $pu?->purchase_price ?? 0);
                            }),
                        Select::make('unit_id')->label('Unit')->required()->live()
                            ->options(fn (Get $get) => ProductUnit::query()->with('unit')->where('product_id', $get('product_id'))->get()
                                ->mapWithKeys(fn ($pu) => [$pu->unit_id => $pu->unit->name . ($pu->is_base ? '' : ' (=' . rtrim(rtrim((string) $pu->conversion_factor, '0'), '.') . ')')]))
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('rate', ProductUnit::query()->where('product_id', $get('product_id'))->where('unit_id', $state)->value('purchase_price') ?? 0)),
                        TextInput::make('qty')->label('मात्रा')->numeric()->required()->minValue(0.001)->default(1),
                        TextInput::make('rate')->label('दर (VAT बाहेक)')->numeric()->required()->minValue(0),
                        TextInput::make('discount')->label('छुट (रु.)')->numeric()->minValue(0)->default(0),
                        TextInput::make('line_total')->label('जम्मा')->disabled()->dehydrated(false)
                            ->formatStateUsing(fn ($state) => $state ? Money::format($state, false, false) : 'Save पछि'),
                    ]),
            ]),

            Section::make('रकम र भुक्तानी')->columns(4)->columnSpanFull()->schema([
                TextInput::make('bill_discount')->label('Bill छुट (रु.)')->numeric()->minValue(0)->default(0),
                TextInput::make('other_charges')->label('ढुवानी / अन्य खर्च (रु.)')->numeric()->minValue(0)->default(0)
                    ->helperText('सामानको लागतमा बाँडिन्छ'),
                TextInput::make('paid_amount')->label('अहिले तिरेको')->numeric()->minValue(0)->default(0),
                Select::make('payment_method')->label('भुक्तानी माध्यम')->options(UI::methods()),
                TextInput::make('payment_reference')->label('Reference')->maxLength(100),
                TextInput::make('grand_total')->label('कुल रकम')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn ($state) => $state ? Money::format($state) : 'Save पछि गणना हुन्छ'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('purchase_no')->label('Purchase नं')->searchable()->placeholder('Draft'),
                UI::bsDate('purchase_date'),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('supplier_invoice_no')->label('Bill नं')->searchable()->toggleable()->visibleFrom('lg'),
                UI::money('grand_total', 'जम्मा'),
                UI::money('balance_due', 'बाँकी'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['draft' => 'Draft', 'confirmed' => 'Confirm', 'cancelled' => 'Cancel']),
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable()->preload(),
                Filter::make('due')->label('बाँकी भएका')->query(fn (Builder $query) => $query->where('balance_due', '>', 0)),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('confirm')->label('Confirm')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (Purchase $p) => $p->status === 'draft' && UI::can('purchase.confirm'))
                    ->requiresConfirmation()->modalDescription('Confirm पछि Stock र Supplier खातामा जान्छ। त्यसपछि edit गर्न मिल्दैन।')
                    ->action(fn (Purchase $p) => UI::run(fn () => app(PurchaseService::class)->confirm($p, auth()->user()), 'खरिद Confirm भयो — Stock थपियो')),
                Action::make('return')->label('फिर्ता')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn (Purchase $p) => $p->status === 'confirmed' && UI::can('purchase_return.create'))
                    ->modalWidth('5xl')
                    ->fillForm(fn (Purchase $p) => ['items' => $p->items()->with(['product', 'unit'])->get()->map(fn ($i) => [
                        'purchase_item_id' => $i->id,
                        'name' => "{$i->product->name} — {$i->qty} {$i->unit->short_name} (फिर्ता भइसकेको base: " . (float) $i->returned_base_qty . ')',
                        'qty' => 0,
                    ])->all(), 'settlement' => 'adjust_due'])
                    ->schema([
                        Repeater::make('items')->label('सामान')->addable(false)->deletable(false)->reorderable(false)->columns(3)->schema([
                            \Filament\Forms\Components\Hidden::make('purchase_item_id'),
                            TextInput::make('name')->label('सामान')->disabled()->columnSpan(2),
                            TextInput::make('qty')->label('फिर्ता मात्रा (खरिदकै unit)')->numeric()->minValue(0)->default(0),
                        ]),
                        TextInput::make('reason')->label('कारण')->required(),
                        Select::make('settlement')->label('मिलान')->options(['adjust_due' => 'Supplier को बाँकीमा घटाउने', 'refund' => 'Supplier ले रकम फिर्ता दियो'])->required()->live(),
                        Select::make('refund_method')->label('रकम आएको माध्यम')->options(UI::methods())->visible(fn (Get $get) => $get('settlement') === 'refund'),
                    ])
                    ->action(fn (Purchase $p, array $data) => UI::run(fn () => app(PurchaseReturnService::class)->create($p, $data['items'], $data['reason'], $data['settlement'], $data['refund_method'] ?? null, auth()->user()), 'Purchase return भयो')),
                Action::make('print')->label('Print')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (Purchase $p) => route('print.purchase', $p))->openUrlInNewTab(),
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Purchase $p) => $p->status !== 'cancelled' && UI::can('purchase.cancel'))
                    ->schema([TextInput::make('reason')->label('Cancel को कारण')->required()])
                    ->requiresConfirmation()->modalDescription('Confirm भएको खरिद cancel गर्दा Stock घट्छ र खाता उल्टिन्छ।')
                    ->action(fn (Purchase $p, array $data) => UI::run(fn () => app(PurchaseService::class)->cancel($p, $data['reason'], auth()->user()), 'खरिद Cancel भयो')),
                DeleteAction::make()->label('Draft हटाउने'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
            'edit' => Pages\EditPurchase::route('/{record}/edit'),
        ];
    }
}
