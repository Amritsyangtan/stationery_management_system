<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SaleResource\Pages;
use App\Filament\Support\UI;
use App\Models\Sale;
use App\Services\Sales\SaleService;
use App\Services\Sales\SalesReturnService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-receipt-percent';

    protected static ?string $navigationLabel = 'बिक्री बिल';

    protected static string|\UnitEnum|null $navigationGroup = 'बिक्री';

    protected static ?string $modelLabel = 'बिक्री';

    protected static ?string $pluralModelLabel = 'बिक्री (Invoices)';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->with(['customer', 'accountCustomer', 'creator']);
        if (! UI::can('sale.view_all')) {
            $q->where('created_by', auth()->id());
        }

        return $q;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('invoice_no')->label('Invoice')->searchable()->copyable(),
                TextColumn::make('sale_date')->label('मिति')->sortable()
                    ->formatStateUsing(fn ($state) => \App\Support\NepaliDate::format($state) . ' ' . $state->format('h:i A')),
                TextColumn::make('buyer')->label('ग्राहक')->state(fn (Sale $record) => $record->buyerName())
                    ->description(fn (Sale $record) => $record->account_customer_id && $record->account_customer_id !== $record->customer_id ? 'खाता: ' . $record->accountCustomer?->name : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))->orWhere('customer_name', 'like', "%{$search}%")),
                TextColumn::make('price_tier')->label('मूल्य')->badge()->formatStateUsing(fn ($state) => $state === 'wholesale' ? 'थोक' : 'खुद्रा')->color(fn ($state) => $state === 'wholesale' ? 'info' : 'gray')->toggleable()->visibleFrom('lg'),
                UI::money('grand_total', 'जम्मा'),
                UI::money('paid_amount', 'प्राप्त')->visibleFrom('md'),
                UI::money('balance_due', 'बाँकी'),
                TextColumn::make('creator.name')->label('Cashier')->toggleable()->visibleFrom('lg'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->filters([
                Filter::make('today')->label('आजको मात्र')->query(fn (Builder $query) => $query->whereDate('sale_date', today())),
                Filter::make('credit')->label('उधारो बाँकी भएका')->query(fn (Builder $query) => $query->where('balance_due', '>', 0)),
                SelectFilter::make('status')->label('Status')->options(['completed' => 'सम्पन्न', 'cancelled' => 'Cancel']),
                SelectFilter::make('price_tier')->label('मूल्य')->options(['retail' => 'खुद्रा', 'wholesale' => 'थोक']),
                SelectFilter::make('created_by')->label('Cashier')->relationship('creator', 'name')->visible(fn () => UI::can('sale.view_all')),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('thermal')->label('80mm Print')->icon('heroicon-o-printer')->url(fn (Sale $record) => route('print.sale', [$record, 'thermal']))->openUrlInNewTab(),
                    Action::make('a4')->label('A4 Print')->icon('heroicon-o-document')->url(fn (Sale $record) => route('print.sale', [$record, 'a4']))->openUrlInNewTab(),
                    Action::make('pdf')->label('PDF')->icon('heroicon-o-document-arrow-down')->url(fn (Sale $record) => route('print.sale', [$record, 'pdf']))->openUrlInNewTab(),
                ])->label('Print')->icon('heroicon-o-printer')->button()->color('gray'),
                Action::make('return')->label('फिर्ता')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn (Sale $record) => $record->status === 'completed' && UI::can('sales_return.create'))
                    ->modalWidth('5xl')
                    ->fillForm(fn (Sale $s) => ['items' => $s->items()->with(['product', 'unit'])->get()->map(fn ($i) => [
                        'sale_item_id' => $i->id,
                        'name' => "{$i->product->name} — " . (float) $i->qty . " {$i->unit->short_name} @ {$i->rate}" . ((float) $i->returned_base_qty ? ' (फिर्ता भइसकेको base: ' . (float) $i->returned_base_qty . ')' : ''),
                        'qty' => 0, 'restock' => true,
                    ])->all(), 'settlement' => $s->account_customer_id ? 'reduce_due' : 'refund', 'refund_method' => 'cash'])
                    ->schema([
                        Repeater::make('items')->label('सामान')->addable(false)->deletable(false)->reorderable(false)->columns(4)->schema([
                            \Filament\Forms\Components\Hidden::make('sale_item_id'),
                            TextInput::make('name')->label('सामान')->disabled()->columnSpan(2),
                            TextInput::make('qty')->label('फिर्ता मात्रा (बिक्रीकै unit)')->numeric()->minValue(0)->default(0),
                            Toggle::make('restock')->label('बिक्रीयोग्य (Stock मा फर्काउने)')->default(true)->inline(false),
                        ]),
                        TextInput::make('reason')->label('कारण')->required(),
                        Select::make('settlement')->label('रकम कसरी मिलाउने')->required()->live()
                            ->options(['refund' => 'नगद/Bank फिर्ता', 'reduce_due' => 'ग्राहकको खातामा जम्मा (Exchange पनि यसैबाट) — दर्ता ग्राहक मात्र']),
                        Select::make('refund_method')->label('फिर्ता माध्यम')->options(UI::methods(false))->visible(fn (Get $get) => $get('settlement') === 'refund'),
                    ])
                    ->action(function (Sale $s, array $data, $livewire) {
                        $r = UI::run(fn () => app(SalesReturnService::class)->create($s, $data['items'], $data['reason'], $data['settlement'], $data['refund_method'] ?? null, auth()->user()));
                        if ($r) {
                            \Filament\Notifications\Notification::make()->title($r->status === 'approved' ? "Return {$r->return_no} भयो — " . Money::format($r->total) : "Return {$r->return_no} स्वीकृतिका लागि पठाइयो")->success()->send();
                            if ($r->status === 'approved') {
                                $livewire->js("window.open('" . route('print.sales-return', [$r->id, 'thermal']) . "', '_blank')");
                            }
                        }
                    }),
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Sale $record) => $record->status === 'completed' && UI::can('sale.cancel'))
                    ->schema([TextInput::make('reason')->label('Cancel को कारण')->required()])
                    ->requiresConfirmation()->modalDescription('Stock फर्किन्छ, खाता र हिसाब उल्टिन्छ। बिल मेटिँदैन — "Cancel" भनेर रहन्छ।')
                    ->action(fn (Sale $s, array $data) => UI::run(fn () => app(SaleService::class)->cancel($s, $data['reason'], auth()->user()), 'बिल Cancel भयो')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSales::route('/')];
    }
}
