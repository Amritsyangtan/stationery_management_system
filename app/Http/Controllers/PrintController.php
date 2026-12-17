<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Services\Printing\InvoiceRenderer;
use App\Services\Sales\SaleService;
use App\Support\Authz;
use Illuminate\Http\Request;
use Picqer\Barcode\BarcodeGeneratorSVG;

class PrintController extends Controller
{
    public function __construct(private InvoiceRenderer $renderer)
    {
    }

    public function sale(Sale $sale, ?string $format = null)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $sale);
        if ($sale->print_count > 0) {
            abort_unless(Authz::can(auth()->user(), 'sale.reprint') || $sale->created_by === auth()->id(), 403, 'Reprint गर्ने अनुमति छैन।');
        }
        $format ??= \App\Models\Setting::get('default_print_format', 'thermal');
        $data = $this->renderer->saleData($sale);
        app(SaleService::class)->markPrinted($sale);

        if ($format === 'pdf') {
            return $this->renderer->pdf('print.a4', ['d' => $data], "{$sale->invoice_no}.pdf");
        }

        return response($this->renderer->html($data, $format));
    }

    public function salesReturn(SalesReturn $salesReturn, ?string $format = null)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $salesReturn);
        $data = $this->renderer->returnData($salesReturn);

        return $format === 'pdf'
            ? $this->renderer->pdf('print.a4', ['d' => $data], "{$salesReturn->return_no}.pdf")
            : response($this->renderer->html($data, $format ?? 'thermal'));
    }

    public function payment(CustomerPayment $customerPayment, ?string $format = null)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $customerPayment);
        $data = $this->renderer->paymentData($customerPayment);

        return $format === 'pdf'
            ? $this->renderer->pdf('print.a4', ['d' => $data], "{$customerPayment->receipt_no}.pdf")
            : response($this->renderer->html($data, $format ?? 'thermal'));
    }

    public function statement(Request $request, Customer $customer)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $customer);
        $from = $request->date('from')?->toDateString() ?? now()->subMonths(3)->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $data = $this->renderer->statementData($customer, $from, $to);

        return $request->boolean('pdf')
            ? $this->renderer->pdf('print.statement', ['d' => $data], "statement-{$customer->code}.pdf")
            : view('print.statement', ['d' => $data, 'pdf' => false]);
    }

    public function purchase(Purchase $purchase, ?string $format = null)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $purchase);
        $data = $this->renderer->purchaseData($purchase);

        return $format === 'pdf'
            ? $this->renderer->pdf('print.purchase', ['d' => $data], "purchase-{$purchase->id}.pdf")
            : view('print.purchase', ['d' => $data, 'pdf' => false]);
    }

    /** Barcode label: ?units[]=productUnitId&copies=2 */
    public function labels(Request $request)
    {
        abort_unless(Authz::can(auth()->user(), 'product.view'), 403);
        $ids = array_filter(array_map('intval', (array) $request->input('units', [])));
        $copies = max(1, min(100, (int) $request->input('copies', 1)));
        $units = ProductUnit::query()->with(['product', 'unit'])->whereIn('id', $ids)->whereNotNull('barcode')->get();
        $gen = new BarcodeGeneratorSVG();
        $labels = [];
        foreach ($units as $u) {
            $type = preg_match('/^\d{13}$/', $u->barcode) ? $gen::TYPE_EAN_13 : $gen::TYPE_CODE_128;
            $svg = $gen->getBarcode($u->barcode, $type, 1.6, 40);
            for ($i = 0; $i < $copies; $i++) {
                $labels[] = ['svg' => $svg, 'code' => $u->barcode, 'name' => $u->product->name, 'unit' => $u->unit->short_name, 'price' => $u->retail_price];
            }
        }

        return view('print.labels', ['labels' => $labels, 'shop' => $this->renderer->shop()]);
    }

    public function productTemplate()
    {
        abort_unless(Authz::can(auth()->user(), 'product.import'), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'name_np', 'category', 'brand', 'base_unit', 'purchase_price', 'retail_price', 'wholesale_price', 'min_selling_price', 'opening_stock', 'min_stock', 'barcode', 'vat_applicable']);
            fputcsv($out, ['Doms Pencil', 'डोम्स पेन्सिल', 'Pen / Pencil', 'Doms', 'pcs', '6', '10', '8', '7', '120', '24', '', 'no']);
            fclose($out);
        }, 'product-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
