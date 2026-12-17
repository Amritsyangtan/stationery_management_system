<?php

namespace App\Services\Numbering;

use App\Models\DocumentSequence;
use App\Models\FiscalYear;
use App\Models\Setting;
use App\Support\NepaliDate;
use Illuminate\Support\Facades\DB;

/**
 * दोहोरिन नदिने, बीचमा नछुट्ने document नम्बर: INV-083/084-0001
 * Sequence row लाई lockForUpdate गरेर नम्बर दिइन्छ।
 */
class DocumentNumberService
{
    public const DEFAULT_PREFIX = [
        'sale' => 'INV',
        'purchase' => 'PUR',
        'purchase_return' => 'PRN',
        'sales_return' => 'SRN',
        'customer_payment' => 'RCPT',
        'supplier_payment' => 'PAY',
        'stock_adjustment' => 'ADJ',
        'expense' => 'EXP',
        'journal' => 'JV',
        'product' => 'PRD',
        'customer' => 'CUS',
        'supplier' => 'SUP',
    ];

    /** यी master code हरू आर्थिक वर्षअनुसार फेरि सुरु हुँदैनन् */
    private const GLOBAL_TYPES = ['product', 'customer', 'supplier'];

    public function next(string $type, $date = null): string
    {
        return DB::transaction(function () use ($type, $date) {
            $global = in_array($type, self::GLOBAL_TYPES, true);
            $fy = $global ? null : (FiscalYear::forDate($date ?? now()) ?? FiscalYear::active());
            $fyId = $fy?->id;

            $seq = $this->lockedSequence($type, $fyId);
            if (! $seq) {
                $start = $type === 'sale' ? max(1, (int) Setting::get('invoice_start_number', 1)) : 1;
                $prefix = $type === 'sale' ? (string) Setting::get('invoice_prefix', 'INV') : self::DEFAULT_PREFIX[$type] ?? strtoupper($type);
                try {
                    DocumentSequence::query()->create([
                        'doc_type' => $type,
                        'fiscal_year_id' => $fyId,
                        'prefix' => $prefix,
                        'next_number' => $start,
                        'padding' => $global ? 5 : 4,
                    ]);
                } catch (\Illuminate\Database\QueryException) {
                    // अर्को request ले भर्खरै बनायो — तल lock गरेर लिन्छौं
                }
                $seq = $this->lockedSequence($type, $fyId);
            }

            $n = (int) $seq->next_number;
            $seq->update(['next_number' => $n + 1]);
            $num = str_pad((string) $n, (int) $seq->padding, '0', STR_PAD_LEFT);

            if ($global) {
                return "{$seq->prefix}-{$num}";
            }
            $fyName = $fy?->name ?? NepaliDate::fiscalYearName($date);

            return "{$seq->prefix}-{$fyName}-{$num}";
        });
    }

    private function lockedSequence(string $type, ?int $fyId): ?DocumentSequence
    {
        return DocumentSequence::query()
            ->where('doc_type', $type)
            ->when($fyId, fn ($q) => $q->where('fiscal_year_id', $fyId), fn ($q) => $q->whereNull('fiscal_year_id'))
            ->lockForUpdate()
            ->first();
    }
}
