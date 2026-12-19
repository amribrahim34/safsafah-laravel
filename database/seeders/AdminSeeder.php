<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * The first admin's credentials come from the environment so they are never committed:
     * set ADMIN_SEEDER_EMAIL and ADMIN_SEEDER_PASSWORD in .env before seeding.
     */
    public function run(): void
    {
        $email = env('ADMIN_SEEDER_EMAIL');
        $password = env('ADMIN_SEEDER_PASSWORD');

        if (! $email || ! $password) {
            $this->command?->warn('AdminSeeder skipped: set ADMIN_SEEDER_EMAIL and ADMIN_SEEDER_PASSWORD in .env to create the first admin.');

            return;
        }

        Admin::firstOrCreate(
            ['email' => $email],
            ['name' => 'Admin', 'password' => bcrypt($password)],
        );
    }
}
