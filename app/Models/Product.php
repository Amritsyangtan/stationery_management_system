<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes, Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'vat_applicable' => 'boolean',
            'opening_posted' => 'boolean',
            'current_stock' => 'decimal:3',
            'avg_cost' => 'decimal:4',
            'min_stock' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'opening_stock' => 'decimal:3',
            'opening_cost' => 'decimal:4',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('conversion_factor');
    }

    public function baseProductUnit(): HasOne
    {
        return $this->hasOne(ProductUnit::class)->where('is_base', true);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function displayName(): string
    {
        return $this->name_np ? "{$this->name_np} ({$this->name})" : $this->name;
    }

    public function isLowStock(): bool
    {
        return (float) $this->current_stock > 0 && (float) $this->current_stock <= (float) $this->min_stock;
    }

    public function stockBreakdown(): string
    {
        return app(\App\Services\Inventory\UnitConverter::class)->breakdown($this, (string) $this->current_stock);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
