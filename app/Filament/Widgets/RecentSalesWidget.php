<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Models\Sale;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentSalesWidget extends TableWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 1;


    public function table(Table $table): Table
    {
        $q = Sale::query()->with('customer')->latest('id');
        if (! UI::can('sale.view_all')) {
            $q->where('created_by', auth()->id());
        }

        return $table->heading('हालैका बिक्री')->query($q)->paginated([5, 10])->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('invoice_no')->label('Invoice'),
                TextColumn::make('buyer')->label('ग्राहक')->state(fn (Sale $record) => $record->buyerName()),
                TextColumn::make('grand_total')->label('जम्मा')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, false, false)),
                TextColumn::make('status')->label('')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->recordActions([
                Action::make('print')->label('')->icon('heroicon-o-printer')->url(fn (Sale $record) => route('print.sale', [$record, 'thermal']))->openUrlInNewTab(),
            ]);
    }
}
