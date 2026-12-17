<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Support\NepaliDate;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/**
 * पछिल्ला १२ BS महिनाको बिक्री र खरिद।
 */
class MonthlySalesPurchaseChart extends ChartWidget
{
    protected static ?int $sort = 2;

    public function getHeading(): ?string
    {
        return 'मासिक बिक्री र खरिद (BS महिना)';
    }

    protected int|string|array $columnSpan = 'full';


    public static function canView(): bool
    {
        return UI::can('report.sales') || UI::can('dashboard.financial');
    }

    protected function getData(): array
    {
        [$y, $m] = NepaliDate::toBs(today());
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $mm = $m - $i;
            $yy = $y;
            while ($mm < 1) {
                $mm += 12;
                $yy--;
            }
            $months[] = [$yy, $mm];
        }
        $start = NepaliDate::toAd($months[0][0], $months[0][1], 1);

        $sales = DB::table('sales')->where('status', 'completed')->where('sale_date', '>=', $start)
            ->selectRaw('DATE(sale_date) d, SUM(grand_total) t')->groupByRaw('DATE(sale_date)')->pluck('t', 'd');
        $purchases = DB::table('purchases')->where('status', 'confirmed')->where('purchase_date', '>=', $start->toDateString())
            ->selectRaw('purchase_date d, SUM(grand_total) t')->groupBy('purchase_date')->pluck('t', 'd');

        $bucket = function ($rows) use ($months) {
            $out = array_fill(0, 12, 0.0);
            foreach ($rows as $d => $t) {
                [$by, $bm] = NepaliDate::toBs($d);
                foreach ($months as $i => [$yy, $mm]) {
                    if ($yy === $by && $mm === $bm) {
                        $out[$i] += (float) $t;
                    }
                }
            }

            return $out;
        };

        return [
            'datasets' => [
                ['label' => 'बिक्री', 'data' => $bucket($sales), 'backgroundColor' => 'rgba(79,70,229,.7)', 'borderColor' => 'rgb(79,70,229)'],
                ['label' => 'खरिद', 'data' => $bucket($purchases), 'backgroundColor' => 'rgba(245,158,11,.6)', 'borderColor' => 'rgb(245,158,11)'],
            ],
            'labels' => array_map(fn ($ym) => NepaliDate::MONTHS[$ym[1] - 1] . ' ' . substr((string) $ym[0], 2), $months),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
