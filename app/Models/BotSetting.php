<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class BotSetting extends Model
{
    protected $primaryKey = 'setting_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'setting_key',
        'setting_value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $row = static::find($key);
        return $row?->setting_value ?? $default;
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $value]
        );
    }

    public static function getDecrypted(string $key, ?string $default = null): ?string
    {
        $raw = static::getValue($key);
        if (!$raw) {
            return $default;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (Throwable) {
            return $raw;
        }
    }

    public static function setEncrypted(string $key, ?string $plain): void
    {
        $value = ($plain !== null && $plain !== '') ? Crypt::encryptString($plain) : null;
        static::setValue($key, $value);
    }
}
