<?php

namespace App\Services\Reports;

use App\Services\Printing\InvoiceRenderer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report export: CSV (Excel मा खुल्ने, UTF-8 BOM सहित), Excel (.xlsx — OpenSpout, Filament सँगै आउँछ), PDF (mPDF)।
 */
class ReportExporter
{
    public function csv(array $report, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$report['title'] . ' — ' . ($report['period'] ?? '')]);
            fputcsv($out, array_values($report['columns']));
            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(fn ($k) => $row[$k] ?? '', array_keys($report['columns'])));
            }
            if (! empty($report['totals'])) {
                fputcsv($out, array_map(fn ($k) => $report['totals'][$k] ?? '', array_keys($report['columns'])));
            }
            fclose($out);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(array $report, string $name): StreamedResponse
    {
        if (! class_exists(\OpenSpout\Writer\XLSX\Writer::class)) {
            return $this->csv($report, $name);
        }

        return response()->streamDownload(function () use ($report) {
            $writer = new \OpenSpout\Writer\XLSX\Writer();
            $writer->openToFile('php://output');
            $row = fn (array $cells) => \OpenSpout\Common\Entity\Row::fromValues($cells);
            $writer->addRow($row([$report['title'], $report['period'] ?? '']));
            $writer->addRow($row(array_values($report['columns'])));
            foreach ($report['rows'] as $r) {
                $writer->addRow($row(array_map(function ($k) use ($r) {
                    $v = $r[$k] ?? '';

                    return is_string($v) && is_numeric($v) ? (float) $v : $v;
                }, array_keys($report['columns']))));
            }
            if (! empty($report['totals'])) {
                $writer->addRow($row(array_map(fn ($k) => isset($report['totals'][$k]) ? (float) $report['totals'][$k] : '', array_keys($report['columns']))));
            }
            $writer->close();
        }, $name . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pdf(array $report, string $name)
    {
        return app(InvoiceRenderer::class)->pdf('print.report', ['report' => $report, 'shop' => app(InvoiceRenderer::class)->shop()], $name . '.pdf');
    }
}
