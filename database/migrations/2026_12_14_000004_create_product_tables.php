<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();                 // PRD-00001
            $table->string('name', 150);
            $table->string('name_np', 150)->nullable();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->decimal('opening_stock', 14, 3)->default(0);  // base unit
            $table->decimal('opening_cost', 14, 4)->default(0);   // प्रति base unit
            $table->boolean('opening_posted')->default(false);
            $table->decimal('min_stock', 14, 3)->default(0);
            $table->decimal('max_stock', 14, 3)->nullable();
            $table->decimal('current_stock', 14, 3)->default(0);  // cache — stock_movements को जोड
            $table->decimal('avg_cost', 14, 4)->default(0);       // Moving weighted average (base unit)
            $table->boolean('vat_applicable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
            $table->index('name_np');
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('conversion_factor', 14, 4)->default(1);   // १ यो unit = कति base unit
            $table->string('barcode', 64)->nullable()->unique();
            $table->decimal('purchase_price', 14, 2)->default(0);
            $table->decimal('retail_price', 14, 2)->default(0);
            $table->decimal('wholesale_price', 14, 2)->default(0);
            $table->decimal('min_selling_price', 14, 2)->default(0);
            $table->decimal('wholesale_min_qty', 14, 3)->nullable();
            $table->boolean('is_base')->default(false);
            $table->boolean('is_default_purchase')->default(false);
            $table->boolean('is_default_sale')->default(false);
            $table->timestamps();
            $table->unique(['product_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('products');
    }
};
