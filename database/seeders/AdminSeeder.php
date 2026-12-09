<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first admin from ADMIN_EMAIL / ADMIN_PASSWORD in .env.
 * If ADMIN_PASSWORD is empty, a random one is generated and printed ONCE.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@example.com');
        $password = env('ADMIN_PASSWORD');
        $generated = false;

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Admin {$email} already exists - left unchanged.");
            return;
        }

        if (! $password) {
            $password = Str::random(16);
            $generated = true;
        }

        $user = new User();
        $user->name = env('ADMIN_NAME', 'Administrator');
        $user->email = $email;
        $user->password = $password; // hashed by the model cast
        $user->is_admin = true;
        $user->save();

        $this->command?->info("Admin created: {$email}");
        if ($generated) {
            $this->command?->warn("Generated password (shown once, save it now): {$password}");
        }
    }
}
