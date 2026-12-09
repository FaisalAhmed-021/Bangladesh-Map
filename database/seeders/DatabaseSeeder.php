<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GeographySeeder::class,
            AdminSeeder::class,
        ]);

        // Starter places are optional: set SEED_STARTER_PLACES=false in .env to skip.
        if (filter_var(env('SEED_STARTER_PLACES', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(StarterPlacesSeeder::class);
        }
    }
}
