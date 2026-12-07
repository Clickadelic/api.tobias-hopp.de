<?php

namespace App\Services\Dashboard;

use App\Models\DashboardSetting;

class DashboardSettingsService
{
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = DashboardSetting::where('slug', $key)->first();

        return $setting?->value ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $setting = DashboardSetting::firstOrNew(['slug' => $key]);
        if (! $setting->exists) {
            $setting->name = $key;
            $setting->type = match (true) {
                is_bool($value) => 'boolean',
                is_array($value) => 'json',
                default => 'string',
            };
        }
        $setting->value = $value;
        $setting->save();
    }

    public function enabled(string $key): bool
    {
        return (bool) $this->get($key, false);
    }

    public function all(): array
    {
        return DashboardSetting::all()
            ->pluck('value', 'slug')
            ->toArray();
    }
}
