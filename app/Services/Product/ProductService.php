<?php

namespace App\Services\Product;

use App\Exceptions\BusinessException;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Services\Inventory\OpeningBalanceService;
use App\Services\Numbering\DocumentNumberService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(private DocumentNumberService $numbers, private OpeningBalanceService $opening)
    {
    }

    public function nextCode(): string
    {
        do {
            $code = $this->numbers->next('product');
        } while (Product::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /** Product save पछि: base unit row सुनिश्चित, एउटा मात्र default, opening stock post */
    public function afterSave(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $product->load('units');
            $base = $product->units->firstWhere('unit_id', $product->base_unit_id);
            if (! $base) {
                $base = $product->units()->create(['unit_id' => $product->base_unit_id, 'conversion_factor' => 1, 'is_base' => true]);
            }
            ProductUnit::query()->where('product_id', $product->id)->update(['is_base' => false]);
            $base->update(['is_base' => true, 'conversion_factor' => 1]);

            foreach (['is_default_sale', 'is_default_purchase'] as $flag) {
                $defaults = ProductUnit::query()->where('product_id', $product->id)->where($flag, true)->pluck('id');
                if ($defaults->isEmpty()) {
                    $base->update([$flag => true]);
                } elseif ($defaults->count() > 1) {
                    ProductUnit::query()->whereIn('id', $defaults->slice(1))->update([$flag => false]);
                }
            }
        });

        if (! $product->opening_posted) {
            $this->opening->postProduct($product->fresh());
        }
    }

    /** In-store EAN-13 barcode: 2 + 11 अंक (product unit id) + check digit */
    public function generateBarcode(ProductUnit $pu): string
    {
        $body = '2' . str_pad((string) $pu->id, 11, '0', STR_PAD_LEFT);
        $code = $body . self::ean13Check($body);
        if (ProductUnit::query()->where('barcode', $code)->where('id', '!=', $pu->id)->exists()) {
            throw new BusinessException("Barcode {$code} पहिले नै प्रयोगमा छ।");
        }
        $pu->update(['barcode' => $code]);

        return $code;
    }

    public static function ean13Check(string $twelve): int
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - ($sum % 10)) % 10;
    }

    /** Barcode / Code बाट product unit खोज्ने (POS scanner) */
    public function findByScan(string $code): ?ProductUnit
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $pu = ProductUnit::query()->with(['product', 'unit'])->where('barcode', $code)->first();
        if ($pu) {
            return $pu;
        }
        $product = Product::query()->where('code', $code)->first();

        return $product ? ProductUnit::query()->with(['product', 'unit'])->where('product_id', $product->id)->where('is_default_sale', true)->first() : null;
    }

    /**
     * CSV import। Columns (पहिलो row header):
     * name, name_np, category, brand, base_unit, purchase_price, retail_price, wholesale_price,
     * min_selling_price, opening_stock, min_stock, barcode, vat_applicable
     *
     * @return array{created:int, errors:array<int,string>}
     */
    public function importCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        if (! $fh) {
            throw new BusinessException('File खोल्न सकिएन।');
        }
        $header = fgetcsv($fh);
        if (! $header) {
            throw new BusinessException('File खाली छ।');
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        foreach (['name', 'category', 'base_unit', 'retail_price'] as $req) {
            if (! in_array($req, $header, true)) {
                throw new BusinessException("CSV मा '{$req}' column चाहिन्छ।");
            }
        }

        $created = 0;
        $errors = [];
        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
            try {
                DB::transaction(function () use ($r, &$created) {
                    $name = trim((string) $r['name']);
                    if ($name === '') {
                        throw new BusinessException('नाम खाली छ');
                    }
                    $unit = Unit::query()->where('short_name', trim((string) $r['base_unit']))->orWhere('name', trim((string) $r['base_unit']))->first()
                        ?? throw new BusinessException("Unit '{$r['base_unit']}' भेटिएन");
                    $category = Category::query()->firstOrCreate(['name' => trim((string) $r['category'])]);
                    $brand = filled($r['brand'] ?? null) ? Brand::query()->firstOrCreate(['name' => trim((string) $r['brand'])]) : null;
                    $barcode = filled($r['barcode'] ?? null) ? trim((string) $r['barcode']) : null;
                    if ($barcode && ProductUnit::query()->where('barcode', $barcode)->exists()) {
                        throw new BusinessException("Barcode {$barcode} पहिले नै छ");
                    }
                    $opening = Money::round($r['opening_stock'] ?? 0, 3);
                    if (! $unit->allows_decimal && ! Money::isWhole($opening)) {
                        throw new BusinessException('Opening stock पूर्णांक हुनुपर्छ');
                    }
                    $product = Product::query()->create([
                        'code' => $this->nextCode(),
                        'name' => $name,
                        'name_np' => $r['name_np'] ?? null,
                        'category_id' => $category->id,
                        'brand_id' => $brand?->id,
                        'base_unit_id' => $unit->id,
                        'opening_stock' => $opening,
                        'opening_cost' => Money::round($r['purchase_price'] ?? 0, 4),
                        'min_stock' => Money::round($r['min_stock'] ?? 0, 3),
                        'vat_applicable' => in_array(strtolower((string) ($r['vat_applicable'] ?? '')), ['1', 'yes', 'y', 'true', 'हो'], true),
                        'created_by' => auth()->id(),
                    ]);
                    $product->units()->create([
                        'unit_id' => $unit->id,
                        'conversion_factor' => 1,
                        'barcode' => $barcode,
                        'purchase_price' => Money::round($r['purchase_price'] ?? 0),
                        'retail_price' => Money::round($r['retail_price'] ?? 0),
                        'wholesale_price' => Money::round($r['wholesale_price'] ?? 0),
                        'min_selling_price' => Money::round($r['min_selling_price'] ?? 0),
                        'is_base' => true, 'is_default_sale' => true, 'is_default_purchase' => true,
                    ]);
                    $this->afterSave($product);
                    $created++;
                });
            } catch (\Throwable $e) {
                $errors[$line] = $e->getMessage();
            }
        }
        fclose($fh);

        return ['created' => $created, 'errors' => $errors];
    }
}
