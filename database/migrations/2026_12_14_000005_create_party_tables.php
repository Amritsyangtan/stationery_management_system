<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('customer_group_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('name', 150);
            $table->string('name_np', 150)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address')->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('contact_person', 100)->nullable();   // विद्यालयका लागि
            $table->string('class', 20)->nullable();             // विद्यार्थी
            $table->string('roll_no', 20)->nullable();
            $table->string('designation', 50)->nullable();       // शिक्षक
            $table->string('guardian_name', 100)->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('opening_posted')->default(false);
            $table->decimal('credit_limit', 14, 2)->nullable();          // null = group default
            $table->enum('price_tier', ['retail', 'wholesale'])->nullable(); // null = group default
            $table->decimal('current_balance', 14, 2)->default(0);       // cache — ledger
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('phone');
            $table->index('name');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address')->nullable();
            $table->string('pan_vat', 20)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('opening_posted')->default(false);
            $table->decimal('current_balance', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });

        foreach (['customer' => 'customers', 'supplier' => 'suppliers'] as $key => $parent) {
            Schema::create("{$key}_ledger_entries", function (Blueprint $table) use ($key, $parent) {
                $table->id();
                $table->foreignId("{$key}_id")->constrained($parent)->restrictOnDelete();
                $table->date('entry_date');
                $table->string('type', 30);       // opening, sale, purchase, payment, return, reversal, adjustment
                $table->decimal('debit', 14, 2)->default(0);
                $table->decimal('credit', 14, 2)->default(0);
                $table->decimal('balance_after', 14, 2)->default(0);
                $table->nullableMorphs('reference');
                $table->string('narration')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(["{$key}_id", 'entry_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_ledger_entries');
        Schema::dropIfExists('customer_ledger_entries');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
    }
};
