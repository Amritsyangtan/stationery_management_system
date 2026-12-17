<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FiscalYear extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // एउटा मात्र चालु आर्थिक वर्ष
        static::saved(function (self $fy) {
            if ($fy->is_active) {
                static::query()->where('id', '!=', $fy->id)->update(['is_active' => false]);
            }
        });
    }

    public static function active(): ?self
    {
        return static::query()->where('is_active', true)->first();
    }

    public static function forDate($date): ?self
    {
        return static::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
    }
}
