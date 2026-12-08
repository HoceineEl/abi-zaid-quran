<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const PAYMENT_REMINDER_TEMPLATE = 'payment_reminder_whatsapp_template';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        return cache()->rememberForever("settings.{$key}", fn (): ?string => static::query()->where('key', $key)->value('value')) ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        cache()->forget("settings.{$key}");
    }
}
