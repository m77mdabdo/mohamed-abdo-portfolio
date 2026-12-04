<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A settings document of the ads dashboard. Keys listed in ENCRYPTED (API tokens) are stored encrypted with
 * APP_KEY, never in plain text.
 *
 * @property array<string, mixed> $value
 */
class AdSetting extends Model
{
    public const ENCRYPTED = ['tracking_secrets'];

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /** @return array<string, mixed> */
    public static function read(string $key): array
    {
        $value = static::query()->where('key', $key)->value('value');
        $value = is_string($value) ? json_decode($value, true) : $value;
        if (in_array($key, self::ENCRYPTED, true) && is_array($value)) {
            try {
                $value = isset($value['enc']) ? json_decode(Crypt::decryptString((string) $value['enc']), true) : [];
            } catch (DecryptException) {
                $value = []; // APP_KEY changed: tokens must be entered again
            }
        }

        return is_array($value) ? $value : [];
    }

    public static function write(string $key, array $value, ?int $by = null): void
    {
        if (in_array($key, self::ENCRYPTED, true)) {
            $value = ['enc' => Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR))];
        }
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by]);
    }
}
