<?php

use App\Support\InitialContent;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Permissions, system roles, stages (with the one that receives the AI handoff) and closing
     * reasons. No user. Always the last migration: every table and column already exists.
     * Idempotent: completes what is missing and never overwrites existing data.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return; // the suite proves InitialContent directly and needs empty tables
        }

        app(InitialContent::class)->install();
    }

    public function down(): void
    {
        // Content is never removed.
    }
};
