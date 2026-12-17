<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\UI;
use App\Models\Product;
use App\Services\Product\ProductService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('import')->label('Excel/CSV Import')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => UI::can('product.import'))
                ->modalDescription('पहिले Template download गरेर भर्नुहोस्। Excel मा "CSV UTF-8" मा save गर्नुहोस्।')
                ->schema([
                    FileUpload::make('file')->label('CSV file')->disk('local')->directory('imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(5120)->required(),
                ])
                ->extraModalFooterActions([
                    Action::make('template')->label('Template Download')->url(route('print.product-template'))->openUrlInNewTab(),
                ])
                ->action(function (array $data) {
                    $path = Storage::disk('local')->path($data['file']);
                    $result = UI::run(fn () => app(ProductService::class)->importCsv($path));
                    Storage::disk('local')->delete($data['file']);
                    if (! $result) {
                        return;
                    }
                    $body = $result['errors'] ? collect($result['errors'])->map(fn ($e, $l) => "Row {$l}: {$e}")->take(15)->implode("\n") : null;
                    Notification::make()->title("{$result['created']} वटा सामान थपिए" . ($result['errors'] ? ', ' . count($result['errors']) . ' row मा त्रुटि' : ''))
                        ->body($body)->color($result['errors'] ? 'warning' : 'success')->persistent()->send();
                }),
            Action::make('export')->label('Export (CSV)')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => UI::can('product.export'))
                ->action(function () {
                    $showCost = UI::can('product.view_cost');

                    return response()->streamDownload(function () use ($showCost) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        fputcsv($out, array_merge(['code', 'name', 'name_np', 'category', 'brand', 'unit', 'factor', 'barcode', 'retail_price', 'wholesale_price', 'min_selling_price'], $showCost ? ['purchase_price', 'avg_cost'] : [], ['stock_base', 'stock', 'min_stock', 'active']));
                        Product::query()->with(['units.unit', 'category', 'brand'])->orderBy('name')->chunk(200, function ($products) use ($out, $showCost) {
                            foreach ($products as $p) {
                                foreach ($p->units as $u) {
                                    fputcsv($out, array_merge(
                                        [$p->code, $p->name, $p->name_np, $p->category?->name, $p->brand?->name, $u->unit?->short_name, $u->conversion_factor, $u->barcode, $u->retail_price, $u->wholesale_price, $u->min_selling_price],
                                        $showCost ? [$u->purchase_price, $p->avg_cost] : [],
                                        [$p->current_stock, $p->stockBreakdown(), $p->min_stock, $p->is_active ? 'yes' : 'no']
                                    ));
                                }
                            }
                        });
                        fclose($out);
                    }, 'products-' . now()->format('Y-m-d') . '.csv');
                }),
        ];
    }
}
