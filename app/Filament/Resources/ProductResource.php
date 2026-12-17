<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\UI;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Subcategory;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Services\Product\ProductService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-cube';

    protected static ?string $navigationLabel = 'सामान';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'सामान';

    protected static ?string $pluralModelLabel = 'सामान (Products)';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    /** Menu badge: कम वा सकिएको stock भएका सामान */
    public static function getNavigationBadge(): ?string
    {
        $n = Product::query()->where('is_active', true)->whereColumn('current_stock', '<=', 'min_stock')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return Product::query()->where('is_active', true)->where('current_stock', '<=', 0)->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'कम वा सकिएको stock';
    }

    public static function form(Schema $schema): Schema
    {
        $hasMovements = fn (?Product $record) => $record && $record->movements()->exists();
        $canPrice = fn (string $operation) => $operation === 'create' || UI::can('product.edit_price');

        return $schema->components([
            Section::make('सामानको विवरण')->columns(3)->columnSpanFull()->schema([
                TextInput::make('code')->label('Code / SKU')->disabled()->dehydrated(false)
                    ->placeholder('Save गर्दा आफैं बन्छ (PRD-00001)'),
                TextInput::make('name')->label('नाम (English)')->required()->maxLength(150),
                TextInput::make('name_np')->label('नाम (नेपाली)')->maxLength(150),
                Select::make('category_id')->label('Category')->relationship('category', 'name', fn ($query) => $query->where('is_active', true))
                    ->searchable()->preload()->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('subcategory_id', null))
                    ->createOptionForm([TextInput::make('name')->label('नाम')->required(), TextInput::make('name_np')->label('नेपाली नाम')]),
                Select::make('subcategory_id')->label('Subcategory')
                    ->options(fn (Get $get) => Subcategory::query()->where('category_id', $get('category_id'))->pluck('name', 'id'))
                    ->searchable(),
                Select::make('brand_id')->label('Brand / Manufacturer')->relationship('brand', 'name')->searchable()->preload()
                    ->createOptionForm([TextInput::make('name')->label('नाम')->required()]),
                Select::make('base_unit_id')->label('Base Unit (सबैभन्दा सानो बेच्ने unit)')
                    ->options(Unit::query()->where('is_active', true)->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->name} ({$u->short_name})"]))
                    ->required()->searchable()->live()
                    ->disabled($hasMovements)->dehydrated()
                    ->helperText('Stock सधैं यही unit मा गनिन्छ। कारोबार भएपछि बदल्न मिल्दैन।'),
                Toggle::make('vat_applicable')->label('VAT लाग्ने')->inline(false),
                Toggle::make('is_active')->label('सक्रिय')->default(true)->inline(false),
                FileUpload::make('image')->label('फोटो')->image()->disk('public')->directory('products')->maxSize(2048)->imageResizeTargetWidth('600'),
                Textarea::make('description')->label('विवरण')->rows(2)->columnSpan(2),
            ]),

            Section::make('Stock (Base Unit मा)')->columns(4)->columnSpanFull()->schema([
                TextInput::make('opening_stock')->label('सुरुको Stock')->numeric()->minValue(0)->default(0)
                    ->disabled(fn (?Product $record) => (bool) $record?->opening_posted)->dehydrated(fn (?Product $record) => ! $record?->opening_posted)
                    ->helperText('Save गर्दा एक पटक मात्र Stock मा जान्छ'),
                TextInput::make('opening_cost')->label('सुरुको Stock को लागत (प्रति base unit)')->numeric()->minValue(0)->default(0)
                    ->disabled(fn (?Product $record) => (bool) $record?->opening_posted)->dehydrated(fn (?Product $record) => ! $record?->opening_posted)
                    ->visible(fn () => UI::can('product.view_cost')),
                TextInput::make('min_stock')->label('न्यूनतम Stock (Alert)')->numeric()->minValue(0)->default(0),
                TextInput::make('max_stock')->label('अधिकतम Stock')->numeric()->minValue(0),
            ]),

            Section::make('Unit, Conversion र मूल्य (खुद्रा / थोक)')->columnSpanFull()
                ->description('उदाहरण (Base = Piece): Piece = १, Dozen = १२, Packet = १०, Box = १२०, Carton = १२००। मूल्य VAT बाहेक।')
                ->schema([
                    Repeater::make('units')->label('')->relationship('units')
                        ->defaultItems(1)->minItems(1)->reorderable(false)->collapsible()
                        ->itemLabel(fn (array $state) => ($u = Unit::find($state['unit_id'] ?? null)) ? "{$u->name} = {$state['conversion_factor']} base" : 'नयाँ unit')
                        ->columns(6)
                        ->schema([
                            Select::make('unit_id')->label('Unit')->options(Unit::query()->where('is_active', true)->pluck('name', 'id'))
                                ->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems()->live()
                                ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                    $base = $get('../../base_unit_id');
                                    if ($state && (int) $state === (int) $base) {
                                        $set('conversion_factor', 1);
                                    } elseif ($state && $base && ($c = UnitConversion::query()->where('from_unit_id', $state)->where('to_unit_id', $base)->first())) {
                                        $set('conversion_factor', (float) $c->factor);
                                    }
                                }),
                            TextInput::make('conversion_factor')->label('= कति Base Unit')->numeric()->required()->minValue(0.0001)->default(1)
                                ->disabled(fn (?ProductUnit $record) => $record && $record->product?->movements()->exists())->dehydrated(),
                            TextInput::make('barcode')->label('Barcode')->maxLength(64)
                                ->unique(ProductUnit::class, 'barcode', ignoreRecord: true)
                                ->helperText('खाली छोडे पछि "Barcode बनाउने" बाट बनाउन मिल्छ'),
                            TextInput::make('purchase_price')->label('खरिद मूल्य')->numeric()->minValue(0)->default(0)
                                ->visible(fn () => UI::can('product.view_cost'))->disabled(fn (string $operation) => ! $canPrice($operation)),
                            TextInput::make('retail_price')->label('खुद्रा मूल्य')->numeric()->minValue(0)->required()->default(0)
                                ->disabled(fn (string $operation) => ! $canPrice($operation)),
                            TextInput::make('wholesale_price')->label('थोक मूल्य')->numeric()->minValue(0)->default(0)
                                ->disabled(fn (string $operation) => ! $canPrice($operation)),
                            TextInput::make('min_selling_price')->label('न्यूनतम बिक्री मूल्य')->numeric()->minValue(0)->default(0)
                                ->disabled(fn (string $operation) => ! $canPrice($operation)),
                            TextInput::make('wholesale_min_qty')->label('थोकका लागि न्यूनतम मात्रा')->numeric()->minValue(0),
                            Toggle::make('is_default_sale')->label('POS default unit')->inline(false),
                            Toggle::make('is_default_purchase')->label('खरिद default unit')->inline(false),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['units.unit', 'category', 'baseUnit']))
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->circular()->toggleable()->visibleFrom('md'),
                TextColumn::make('code')->label('Code')->sortable()->searchable()->copyable()->visibleFrom('md'),
                TextColumn::make('name')->label('सामान')->sortable()->wrap()
                    ->description(fn (Product $r) => $r->name_np)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($query) => $query
                        ->where('name', 'like', "%{$search}%")->orWhere('name_np', 'like', "%{$search}%")->orWhere('code', $search)
                        ->orWhereHas('units', fn ($u) => $u->where('barcode', $search)))),
                TextColumn::make('category.name')->label('Category')->sortable()->toggleable()->visibleFrom('lg'),
                TextColumn::make('stock')->label('Stock')->state(fn (Product $r) => $r->stockBreakdown())
                    ->badge()->color(fn (Product $r) => Money::cmp($r->current_stock, 0) <= 0 ? 'danger' : ($r->isLowStock() ? 'warning' : 'success')),
                TextColumn::make('retail')->label('खुद्रा (base)')->alignEnd()
                    ->state(fn (Product $r) => Money::format($r->units->firstWhere('is_base', true)?->retail_price ?? 0, false, false)),
                TextColumn::make('wholesale')->label('थोक (base)')->alignEnd()->toggleable()->visibleFrom('md')
                    ->state(fn (Product $r) => Money::format($r->units->firstWhere('is_base', true)?->wholesale_price ?? 0, false, false)),
                TextColumn::make('avg_cost')->label('औसत लागत')->alignEnd()->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => UI::can('product.view_cost'))->formatStateUsing(fn ($state) => Money::format($state, false, false)),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'सक्रिय' : 'निष्क्रिय')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name')->preload(),
                SelectFilter::make('brand_id')->label('Brand')->relationship('brand', 'name')->preload(),
                SelectFilter::make('stock_status')->label('Stock अवस्था')->options(['low' => 'कम', 'out' => 'सकिएको'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'low' => $query->where('current_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock'),
                        'out' => $query->where('current_stock', '<=', 0),
                        default => $query,
                    }),
                TernaryFilter::make('is_active')->label('सक्रिय'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('ledger')->label('Stock Ledger')->icon('heroicon-o-queue-list')->color('gray')
                    ->visible(fn () => UI::can('report.stock'))
                    ->url(fn (Product $r) => \App\Filament\Pages\Reports::getUrl(['report' => 'stock_movement', 'product_id' => $r->id])),
                Action::make('toggleActive')->label(fn (Product $r) => $r->is_active ? 'निष्क्रिय' : 'सक्रिय')
                    ->icon('heroicon-o-power')->color(fn (Product $r) => $r->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()->visible(fn () => UI::can('product.update'))
                    ->action(fn (Product $r) => $r->update(['is_active' => ! $r->is_active])),
            ])
            ->toolbarActions([
                BulkAction::make('barcodes')->label('Barcode बनाउने')->icon('heroicon-o-qr-code')
                    ->visible(fn () => UI::can('product.update'))
                    ->action(function (Collection $records) {
                        $n = 0;
                        foreach ($records as $p) {
                            foreach ($p->units()->whereNull('barcode')->get() as $pu) {
                                UI::run(fn () => app(ProductService::class)->generateBarcode($pu)) && $n++;
                            }
                        }
                        \Filament\Notifications\Notification::make()->title("{$n} वटा barcode बने")->success()->send();
                    }),
                BulkAction::make('labels')->label('Barcode Label Print')->icon('heroicon-o-printer')
                    ->schema([TextInput::make('copies')->label('प्रति unit कति वटा')->numeric()->default(1)->minValue(1)->maxValue(100)])
                    ->action(function (Collection $records, array $data, $livewire) {
                        $ids = ProductUnit::query()->whereIn('product_id', $records->pluck('id'))->whereNotNull('barcode')->pluck('id')->all();
                        $url = route('print.labels', ['units' => $ids, 'copies' => $data['copies']]);
                        $livewire->js("window.open('{$url}', '_blank')");
                    }),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'name_np', 'code'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
