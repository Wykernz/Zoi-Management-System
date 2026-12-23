<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class SettingService
{
    public const CACHE_KEY = 'zoi.settings.all';

    /**
     * Load and cache all settings as a key => typed value array.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            return Setting::query()
                ->get(['key', 'value', 'type'])
                ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->typedValue()])
                ->all();
        });
    }

    /**
     * Retrieve a typed setting value using the cached settings map.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Update or create a setting value and immediately clear the cache.
     */
    public function set(string $key, mixed $value, string $group = 'general', string $type = 'string', ?User $actor = null): Setting
    {
        $storedValue = match ($type) {
            'boolean' => $value ? 'true' : 'false',
            'json' => json_encode($value),
            default => (string) $value,
        };

        $setting = Setting::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $storedValue,
                'type' => $type,
                'updated_by' => $actor?->id,
            ]
        );

        $this->clearCache();

        return $setting;
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
