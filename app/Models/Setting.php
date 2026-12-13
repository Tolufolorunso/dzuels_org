<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
    ];

    /**
     * Cache key for settings storage.
     */
    public const CACHE_KEY = 'dzuels_site_settings';

    /**
     * Application-scoped container key for per-request settings memoization.
     */
    protected const MEMORY_KEY = 'dzuels.site_settings_memory';

    /**
     * Retrieve a setting value by key with optional default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = static::allCached();

        if (! array_key_exists($key, $settings)) {
            return $default;
        }

        return $settings[$key];
    }

    /**
     * Retrieve all configured non-empty contact phone numbers in priority order.
     *
     * @return array<int, string>
     */
    public static function getPhoneNumbers(): array
    {
        $numbers = [];
        for ($i = 1; $i <= 5; $i++) {
            $phone = trim((string) static::get("contact_phone_{$i}", ''));
            if ($phone !== '') {
                $numbers[] = $phone;
            }
        }

        if (empty($numbers)) {
            $numbers[] = '+234 904 249 3883';
        }

        return $numbers;
    }

    /**
     * Retrieve the primary contact telephone number with safe fallback.
     */
    public static function getPrimaryPhone(): string
    {
        $numbers = static::getPhoneNumbers();

        return $numbers[0] ?? '+234 904 249 3883';
    }

    /**
     * Retrieve the site logo public URL with fallback to default brand asset.
     */
    public static function getLogoUrl(): string
    {
        $logo = static::get('site_logo');

        if ($logo && is_string($logo) && trim($logo) !== '') {
            $trimmed = trim($logo);
            if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
                return $trimmed;
            }

            return asset($trimmed);
        }

        return asset('front/images/logo.png');
    }

    /**
     * Sensitive setting keys stored encrypted and excluded from general cached config.
     *
     * @var list<string>
     */
    protected const SECRET_KEYS = [
        'gemini_api_key',
    ];

    /**
     * Set or update a setting value.
     */
    public static function set(string $key, mixed $value, string $type = 'string', string $group = 'general'): self
    {
        if (in_array($key, self::SECRET_KEYS, true)) {
            $trimmed = is_string($value) ? trim($value) : '';
            $serializedValue = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
        } else {
            $serializedValue = match ($type) {
                'json' => is_array($value) ? json_encode($value) : $value,
                'boolean' => $value ? '1' : '0',
                default => $value === null ? null : (string) $value,
            };
        }

        $setting = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $serializedValue,
                'type' => $type,
                'group' => $group,
            ]
        );

        static::clearCache();

        return $setting;
    }

    /**
     * Batch upsert multiple non-secret settings with a single cache invalidation.
     *
     * @param  array<int, array{key: string, value: mixed, type: string, group: string}>  $entries
     */
    public static function setMany(array $entries): void
    {
        $now = now();
        $rows = [];

        foreach ($entries as $entry) {
            $key = $entry['key'];
            $value = $entry['value'];
            $type = $entry['type'] ?? 'string';
            $group = $entry['group'] ?? 'general';

            if (in_array($key, self::SECRET_KEYS, true)) {
                $trimmed = is_string($value) ? trim($value) : '';
                $serialized = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
            } else {
                $serialized = match ($type) {
                    'json' => is_array($value) ? json_encode($value) : $value,
                    'boolean' => $value ? '1' : '0',
                    default => $value === null ? null : (string) $value,
                };
            }

            $rows[] = [
                'key' => $key,
                'value' => $serialized,
                'type' => $type,
                'group' => $group,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            static::upsert($rows, ['key'], ['value', 'type', 'group', 'updated_at']);
            static::clearCache();
        }
    }

    /**
     * Retrieve all settings grouped by their group identifier.
     */
    public static function allGrouped(): array
    {
        return static::all()->groupBy('group')->map(function ($items) {
            return $items->pluck('value', 'key');
        })->toArray();
    }

    /**
     * Retrieve all settings as key => casted value array cached in memory/cache.
     */
    public static function allCached(): array
    {
        if (app()->bound(static::MEMORY_KEY)) {
            return app(static::MEMORY_KEY);
        }

        try {
            $settings = Cache::rememberForever(self::CACHE_KEY, function () {
                return static::all()
                    ->reject(fn ($setting) => in_array($setting->key, self::SECRET_KEYS, true))
                    ->mapWithKeys(function ($setting) {
                        return [$setting->key => static::castValue($setting->value, $setting->type)];
                    })->toArray();
            });

            app()->instance(static::MEMORY_KEY, $settings);

            return $settings;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Retrieve and decrypt a sensitive setting value.
     */
    public static function getSecret(string $key, mixed $default = null): ?string
    {
        try {
            $raw = static::where('key', $key)->value('value');
        } catch (\Throwable) {
            return is_string($default) ? $default : null;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return is_string($default) ? $default : null;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return $raw;
        }
    }

    /**
     * Cast raw string value to native PHP type according to setting definition.
     */
    public static function castValue(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'integer', 'int' => (int) $value,
            'boolean', 'bool' => in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            'json', 'array' => json_decode($value, true) ?? [],
            default => $value,
        };
    }

    /**
     * Retrieve the configured Google Gemini API key with fallback to config.
     */
    public static function getGeminiApiKey(): ?string
    {
        $dbKey = trim((string) static::getSecret('gemini_api_key', ''));

        return $dbKey !== '' ? $dbKey : config('services.gemini.api_key');
    }

    /**
     * Determine whether a Gemini API key is configured in database or environment config.
     */
    public static function hasGeminiApiKey(): bool
    {
        return trim((string) static::getGeminiApiKey()) !== '';
    }

    /**
     * Retrieve the configured Google Gemini model with fallback to default.
     */
    public static function getGeminiModel(): string
    {
        $model = trim((string) static::get('gemini_model', ''));

        return $model !== '' ? $model : (string) config('services.gemini.model', 'gemini-1.5-flash');
    }

    /**
     * Invalidate the settings cache.
     */
    public static function clearCache(): void
    {
        app()->forgetInstance(static::MEMORY_KEY);
        Cache::forget(self::CACHE_KEY);
        Cache::forget('impact_stats_api');
    }
}
