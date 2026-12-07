<?php

namespace Database\Seeders;

use App\Models\DashboardSetting;
use Illuminate\Database\Seeder;

class DashboardSettingsSeeder extends Seeder
{
    public function run(): void
    {
        DashboardSetting::firstOrCreate(
            ['slug' => 'registration_enabled'],
            [
                'name' => 'Registrierung aktiviert',
                'group' => 'authentication',
                'type' => 'boolean',
                'value' => true,
            ]
        );
    }
}
