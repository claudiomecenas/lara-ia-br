<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The central database has no business data, and the default content of a company (stages, closing reasons,
 * permissions and system roles) is installed when the company is created. Seeding creates the two example
 * companies, and only in the local environment: anywhere else it does nothing.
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
