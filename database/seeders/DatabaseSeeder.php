<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Stages, closing reasons, permissions, roles and the team's users come from the migrations
 * (App\Support\InitialContent). Seeding only adds sample data, and only in the local environment.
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
