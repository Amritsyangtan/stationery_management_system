<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockAdjustmentResource\Pages;
use App\Filament\Support\UI;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockAdjustment;
use App\Services\Inventory\StockAdjustmentService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockAdjustmentResource extends Resource
{
    protected static ?string $model = StockAdjustment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-adjustments-horizontal';

    protected static ?string $navigationLabel = 'Stock मिलान';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Stock Adjustment';

    protected static ?string $pluralModelLabel = 'Stock Adjustment (बिग्रिएको / हराएको / गन्ती)';

    protected static ?int $navigationSort = 11;

    public static function getNavigationBadge(): ?string
    {
        $n = StockAdjustment::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'स्वीकृत गर्न बाँकी';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                UI::datePicker('adjustment_date')->required()->maxDate(now()),
                Select::make('type')->label('प्रकार')->required()->live()->options([
                    'damage' => 'बिग्रिएको (Damage)', 'lost' => 'हराएको (Lost)', 'count' => 'भौतिक गन्ती फरक', 'correction' => 'सुधार (Correction)',
                ]),
                TextInput::make('reason')->label('कारण')->required()->maxLength(255),
            ]),
            Repeater::make('items')->label('सामान')->relationship('items')->minItems(1)->columns(5)->columnSpanFull()
                ->schema([
                    Select::make('product_id')->label('सामान')->required()->searchable()->columnSpan(2)->live()
                        ->getSearchResultsUsing(fn (string $search) => Product::query()->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', $search))
                            ->limit(30)->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} (stock: {$p->stockBreakdown()})"]))
                        ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                        ->afterStateUpdated(fn ($state, Set $set) => $set('unit_id', Product::find($state)?->base_unit_id)),
                    Select::make('unit_id')->label('Unit')->required()
                        ->options(fn (Get $get) => ProductUnit::query()->with('unit')->where('product_id', $get('product_id'))->get()->mapWithKeys(fn ($pu) => [$pu->unit_id => $pu->unit->name])),
                    Select::make('direction')->label('Stock')->required()->default('out')
                        ->options(['out' => 'घटाउने (−)', 'in' => 'बढाउने (+)'])
                        ->disableOptionWhen(fn (string $value, Get $get) => $value === 'in' && in_array($get('../../type'), ['damage', 'lost'], true)),
                    TextInput::make('qty')->label('मात्रा')->numeric()->required()->minValue(0.001),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['items.product', 'creator', 'approver']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('adjustment_no')->label('नं')->searchable(),
                UI::bsDate('adjustment_date'),
                TextColumn::make('type')->label('प्रकार')->badge()->formatStateUsing(fn ($state) => ['damage' => 'बिग्रिएको', 'lost' => 'हराएको', 'count' => 'गन्ती', 'correction' => 'सुधार'][$state] ?? $state),
                TextColumn::make('items_list')->label('सामान')->wrap()
                    ->state(fn (StockAdjustment $a) => $a->items->map(fn ($i) => ($i->direction === 'in' ? '+' : '−') . (float) $i->qty . ' ' . $i->product?->name)->implode(', ')),
                TextColumn::make('reason')->label('कारण')->limit(30),
                TextColumn::make('creator.name')->label('बनाउने'),
                TextColumn::make('approver.name')->label('निर्णय गर्ने')->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'बाँकी', 'approved' => 'स्वीकृत', 'rejected' => 'अस्वीकृत'])])
            ->recordActions([
                EditAction::make(),
                Action::make('approve')->label('स्वीकृत')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (StockAdjustment $a) => $a->status === 'pending' && UI::can('stock_adjustment.approve'))
                    ->requiresConfirmation()->modalDescription('स्वीकृत गरेपछि Stock परिवर्तन हुन्छ र हिसाबमा नोक्सान/फाइदा जान्छ।')
                    ->action(fn (StockAdjustment $a) => UI::run(fn () => app(StockAdjustmentService::class)->approve($a, auth()->user()), 'Adjustment स्वीकृत — Stock मिलाइयो')),
                Action::make('reject')->label('अस्वीकृत')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (StockAdjustment $a) => $a->status === 'pending' && UI::can('stock_adjustment.approve'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])
                    ->action(fn (StockAdjustment $a, array $data) => UI::run(fn () => app(StockAdjustmentService::class)->reject($a, $data['reason'], auth()->user()), 'अस्वीकृत')),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockAdjustments::route('/'),
            'create' => Pages\CreateStockAdjustment::route('/create'),
            'edit' => Pages\EditStockAdjustment::route('/{record}/edit'),
        ];
    }
}
