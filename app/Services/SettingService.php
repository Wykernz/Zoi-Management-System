<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;

class SettingService
{
    /**
     * Retrieve a typed setting value from the database.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = Setting::where('key', $key)->first();

        return $setting ? $setting->typedValue() : $default;
    }

    /**
     * Update or create a setting value cleanly.
     */
    public function set(string $key, mixed $value, string $group = 'general', string $type = 'string', ?User $actor = null): Setting
    {
        $storedValue = match ($type) {
            'boolean' => $value ? 'true' : 'false',
            'json' => json_encode($value),
            default => (string) $value,
        };

        return Setting::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $storedValue,
                'type' => $type,
                'updated_by' => $actor?->id,
            ]
        );
    }
}
