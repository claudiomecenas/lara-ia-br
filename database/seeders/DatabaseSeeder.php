<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Stages, closing reasons, permissions and system roles come from the migrations
 * (App\Support\InitialContent), which create no user. Seeding adds the example users and the
 * sample data, and only in the local environment: anywhere else it does nothing.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
