<?php

namespace Database\Seeders;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Seeder;

class QuoteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Sample quotes may only be seeded locally or in tests.');
        }

        $user = User::query()->whereNotNull('quote_handle')->firstOrFail();

        Quote::factory()->count(3)->for($user)->create();
    }
}
