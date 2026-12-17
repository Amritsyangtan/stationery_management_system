<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = ['id'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = cache()->rememberForever('shop_settings', fn () => static::query()->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all());

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'group' => $group]);
        cache()->forget('shop_settings');
    }

    public static function allValues(): array
    {
        return static::query()->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all();
    }
}
