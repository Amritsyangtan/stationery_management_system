<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes, Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'opening_posted' => 'boolean',
            'current_balance' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'opening_balance' => 'decimal:2',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'school_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Customer::class, 'school_id');
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(CustomerLedgerEntry::class)->orderBy('id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'account_customer_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function effectiveCreditLimit(): float
    {
        return (float) ($this->credit_limit ?? $this->group?->default_credit_limit ?? 0);
    }

    public function effectivePriceTier(): string
    {
        return $this->price_tier ?? $this->group?->default_price_tier ?? 'retail';
    }

    public function canBuyOnCredit(): bool
    {
        return $this->is_active && (bool) $this->group?->allow_credit && $this->group?->code !== CustomerGroup::WALKIN;
    }

    public function isSchool(): bool
    {
        return $this->group?->code === CustomerGroup::SCHOOL;
    }

    public function displayName(): string
    {
        $g = $this->group?->name_np ?? '';
        return trim("{$this->name} [{$g}]" . ($this->phone ? " {$this->phone}" : ''));
    }
}
