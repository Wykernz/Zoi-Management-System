<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * Skip writing `last_used_at` on every authenticated request when already
     * updated within the last 15 minutes (saves a cross-region SQL UPDATE).
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists && count($this->getDirty()) === 1 && $this->isDirty('last_used_at')) {
            $original = $this->getOriginal('last_used_at');
            if ($original !== null) {
                $originalCarbon = $original instanceof Carbon
                    ? $original
                    : Carbon::parse((string) $original);

                if ($originalCarbon->gt(now()->subMinutes(15))) {
                    return true;
                }
            }
        }

        return parent::save($options);
    }
}
