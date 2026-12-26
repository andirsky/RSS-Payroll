<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('settings'));
        static::deleted(fn () => Cache::forget('settings'));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever('settings', fn () => static::pluck('value', 'key')->all())[$key] ?? $default;
    }

    public static function number(string $key, float $default = 0): float
    {
        return (float) static::get($key, $default);
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value] + (static::where('key', $key)->exists() ? [] : ['label' => $key]));
    }
}
