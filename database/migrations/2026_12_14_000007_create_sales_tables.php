<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('sale_date');
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();          // किन्ने व्यक्ति (null = walk-in)
            $table->foreignId('account_customer_id')->nullable()->constrained('customers')->restrictOnDelete(); // कसको खातामा (उधारो)
            $table->string('customer_name')->nullable();     // walk-in को नाम (वैकल्पिक)
            $table->enum('price_tier', ['retail', 'wholesale'])->default('retail');
            $table->enum('status', ['completed', 'cancelled'])->default('completed');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('item_discount', 14, 2)->default(0);
            $table->decimal('bill_discount', 14, 2)->default(0);
            $table->decimal('taxable_amount', 14, 2)->default(0);
            $table->decimal('non_taxable_amount', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('tendered_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('due_amount', 14, 2)->default(0);
            $table->decimal('balance_due', 14, 2)->default(0);     // पछि असुली/return पछि
            $table->decimal('change_amount', 14, 2)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->unsignedInteger('print_count')->default(0);
            $table->string('notes')->nullable();
            $table->string('credit_override_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['sale_date', 'status']);
            $table->index(['account_customer_id', 'balance_due']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->decimal('conversion_factor', 14, 4);
            $table->decimal('base_qty', 14, 3);
            $table->enum('price_tier', ['retail', 'wholesale'])->default('retail');
            $table->decimal('list_rate', 14, 2);
            $table->decimal('rate', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('bill_discount_share', 14, 2)->default(0);
            $table->decimal('taxable_amount', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->decimal('unit_cost', 14, 4);          // बिक्री बेलाको WAC (base unit)
            $table->decimal('cost_total', 14, 2);
            $table->decimal('returned_base_qty', 14, 3)->default(0);
            $table->timestamps();
            $table->index('product_id');
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['cash', 'bank', 'qr']);
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        Schema::create('held_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100)->nullable();
            $table->json('cart');
            $table->timestamps();
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 40)->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->string('reason');
            $table->decimal('amount_excl_vat', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('cost_restocked', 14, 2)->default(0);
            $table->enum('settlement', ['refund', 'reduce_due', 'store_credit']);
            $table->enum('refund_method', ['cash', 'bank', 'qr'])->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['return_date', 'status']);
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('amount_excl_vat', 14, 2);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('unit_cost', 14, 4);
            $table->boolean('restock')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 40)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->enum('method', ['cash', 'bank', 'qr', 'cheque']);
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('reference')->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reverse_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('payment_date');
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->morphs('payment');      // CustomerPayment / SupplierPayment / SalesReturn / PurchaseReturn
            $table->morphs('invoice');      // Sale / Purchase
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payment_allocations', 'customer_payments', 'sales_return_items', 'sales_returns', 'held_bills', 'sale_payments', 'sale_items', 'sales'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
