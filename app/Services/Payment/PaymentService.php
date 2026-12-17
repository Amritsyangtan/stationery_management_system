<?php

namespace App\Services\Payment;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\PaymentAllocation;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Party\PartyLedgerService;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ग्राहकबाट असुली र Supplier लाई भुक्तानी।
 * रकम पुराना बिलमा पहिले (FIFO) लाग्छ — कुन बिल कति बाँकी देखिन्छ।
 */
class PaymentService
{
    public function __construct(
        private LedgerService $ledger,
        private PartyLedgerService $parties,
        private DocumentNumberService $numbers,
    ) {
    }

    public function collect(Customer $customer, mixed $amount, string $method, $date, ?string $reference, ?string $notes, User $user): CustomerPayment
    {
        Authz::require($user, 'customer_payment.create', 'असुली गर्ने अनुमति छैन।');
        $amount = Money::round($amount);
        if (Money::cmp($amount, 0) <= 0) {
            throw new BusinessException('रकम ० भन्दा बढी हुनुपर्छ।');
        }
        $this->assertMethod($method, true);

        return DB::transaction(function () use ($customer, $amount, $method, $date, $reference, $notes, $user) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $account = Account::forMethod($method);
            $payment = CustomerPayment::query()->create([
                'receipt_no' => $this->numbers->next('customer_payment', $date),
                'customer_id' => $customer->id,
                'payment_date' => $date,
                'amount' => $amount,
                'method' => $method,
                'account_id' => $account->id,
                'reference' => $reference,
                'notes' => $notes,
                'created_by' => $user->id,
            ]);
            $this->parties->customer($customer, $date, 'payment', 0, $amount, $payment, "असुली {$payment->receipt_no}");
            $this->ledger->post($date, $payment, "ग्राहक असुली {$payment->receipt_no} — {$customer->name}", [
                ['account' => $account->code, 'debit' => $amount],
                ['account' => Account::RECEIVABLE, 'credit' => $amount, 'party' => $customer],
            ]);

            $this->allocate($payment, $amount, Sale::query()
                ->where('account_customer_id', $customer->id)->where('status', 'completed')->where('balance_due', '>', 0)
                ->orderBy('sale_date')->orderBy('id')->lockForUpdate()->get());

            return $payment;
        });
    }

    public function reverseCustomerPayment(CustomerPayment $payment, string $reason, User $user): CustomerPayment
    {
        Authz::require($user, 'customer_payment.reverse', 'असुली उल्टाउने अनुमति छैन।');
        if (blank($reason)) {
            throw new BusinessException('कारण लेख्नुहोस्।');
        }

        return DB::transaction(function () use ($payment, $reason, $user) {
            $payment = CustomerPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->reversed_at) {
                throw new BusinessException('पहिले नै उल्टाइसकिएको छ।');
            }
            $customer = Customer::query()->lockForUpdate()->findOrFail($payment->customer_id);
            $date = now()->toDateString();
            $this->parties->customer($customer, $date, 'reversal', $payment->amount, 0, $payment, "असुली उल्टो {$payment->receipt_no}");
            $this->ledger->reverseFor($payment, $date, "असुली {$payment->receipt_no}");
            $this->unallocate($payment);
            $payment->update(['reversed_at' => now(), 'reversed_by' => $user->id, 'reverse_reason' => $reason]);
            $payment->logAction('reversed', $reason);

            return $payment;
        });
    }

    public function paySupplier(Supplier $supplier, mixed $amount, string $method, $date, ?string $reference, ?string $notes, User $user, ?Purchase $purchase = null): SupplierPayment
    {
        Authz::require($user, 'supplier_payment.create', 'Supplier भुक्तानी गर्ने अनुमति छैन।');
        $amount = Money::round($amount);
        if (Money::cmp($amount, 0) <= 0) {
            throw new BusinessException('रकम ० भन्दा बढी हुनुपर्छ।');
        }
        $this->assertMethod($method, true);

        return DB::transaction(function () use ($supplier, $amount, $method, $date, $reference, $notes, $user, $purchase) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplier->id);
            $account = Account::forMethod($method);
            $payment = SupplierPayment::query()->create([
                'payment_no' => $this->numbers->next('supplier_payment', $date),
                'supplier_id' => $supplier->id,
                'purchase_id' => $purchase?->id,
                'payment_date' => $date,
                'amount' => $amount,
                'method' => $method,
                'account_id' => $account->id,
                'reference' => $reference,
                'notes' => $notes,
                'created_by' => $user->id,
            ]);
            $this->parties->supplier($supplier, $date, 'payment', $amount, 0, $payment, "भुक्तानी {$payment->payment_no}");
            $this->ledger->post($date, $payment, "Supplier भुक्तानी {$payment->payment_no} — {$supplier->name}", [
                ['account' => Account::PAYABLE, 'debit' => $amount, 'party' => $supplier],
                ['account' => $account->code, 'credit' => $amount],
            ]);

            $open = Purchase::query()->where('supplier_id', $supplier->id)->where('status', 'confirmed')->where('balance_due', '>', 0)
                ->when($purchase, fn ($q) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $purchase->id]))
                ->orderBy('purchase_date')->orderBy('id')->lockForUpdate()->get();
            $this->allocate($payment, $amount, $open);

            return $payment;
        });
    }

    public function reverseSupplierPayment(SupplierPayment $payment, string $reason, User $user): SupplierPayment
    {
        Authz::require($user, 'supplier_payment.reverse', 'भुक्तानी उल्टाउने अनुमति छैन।');
        if (blank($reason)) {
            throw new BusinessException('कारण लेख्नुहोस्।');
        }

        return DB::transaction(function () use ($payment, $reason, $user) {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->reversed_at) {
                throw new BusinessException('पहिले नै उल्टाइसकिएको छ।');
            }
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($payment->supplier_id);
            $date = now()->toDateString();
            $this->parties->supplier($supplier, $date, 'reversal', 0, $payment->amount, $payment, "भुक्तानी उल्टो {$payment->payment_no}");
            $this->ledger->reverseFor($payment, $date, "भुक्तानी {$payment->payment_no}");
            $this->unallocate($payment);
            $payment->update(['reversed_at' => now(), 'reversed_by' => $user->id, 'reverse_reason' => $reason]);
            $payment->logAction('reversed', $reason);

            return $payment;
        });
    }

    private function allocate(Model $payment, string $amount, $invoices): void
    {
        $left = $amount;
        foreach ($invoices as $inv) {
            if (Money::cmp($left, 0) <= 0) {
                break;
            }
            $apply = Money::min($left, $inv->balance_due);
            $inv->update(['balance_due' => Money::round(Money::sub($inv->balance_due, $apply))]);
            PaymentAllocation::query()->create([
                'payment_type' => $payment->getMorphClass(), 'payment_id' => $payment->getKey(),
                'invoice_type' => $inv->getMorphClass(), 'invoice_id' => $inv->getKey(), 'amount' => Money::round($apply),
            ]);
            $left = Money::sub($left, $apply);
        }
        // बाँकी रहेको रकम advance को रूपमा खातामा बस्छ (balance ऋणात्मक)
    }

    private function unallocate(Model $payment): void
    {
        $allocs = PaymentAllocation::query()->where('payment_type', $payment->getMorphClass())->where('payment_id', $payment->getKey())->get();
        foreach ($allocs as $a) {
            $inv = $a->invoice()->lockForUpdate()->first();
            if ($inv && in_array($inv->status, ['completed', 'confirmed'], true)) {
                $inv->update(['balance_due' => Money::round(Money::add($inv->balance_due, $a->amount))]);
            }
            $a->delete();
        }
    }

    private function assertMethod(string $method, bool $allowCheque): void
    {
        $ok = $allowCheque ? ['cash', 'bank', 'qr', 'cheque'] : ['cash', 'bank', 'qr'];
        if (! in_array($method, $ok, true)) {
            throw new BusinessException('भुक्तानी माध्यम मिलेन।');
        }
    }
}
