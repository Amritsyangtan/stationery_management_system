<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_cash' => 'boolean',
            'is_bank' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public const CASH = '1000';
    public const BANK = '1010';
    public const QR = '1020';
    public const RECEIVABLE = '1100';
    public const INVENTORY = '1200';
    public const VAT_RECEIVABLE = '1300';
    public const PAYABLE = '2000';
    public const VAT_PAYABLE = '2100';
    public const OPENING_EQUITY = '3000';
    public const SALES = '4000';
    public const SALES_RETURN = '4100';
    public const INVENTORY_GAIN = '4300';
    public const COGS = '5000';
    public const INVENTORY_LOSS = '5100';
    public const EXPENSE = '6000';

    public static function byCode(string $code): self
    {
        return static::query()->where('code', $code)->firstOrFail();
    }

    public static function forMethod(string $method): self
    {
        return static::byCode(match ($method) {
            'cash' => self::CASH,
            'qr' => self::QR,
            default => self::BANK,
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransactionLine::class);
    }
}
