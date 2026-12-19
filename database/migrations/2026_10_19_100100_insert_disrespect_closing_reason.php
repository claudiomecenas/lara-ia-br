<?php

use App\Support\InitialContent;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Adds the "Desrespeito" closing reason the Bela uses. Idempotent.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return; // the suite proves InitialContent directly and needs empty tables
        }

        app(InitialContent::class)->installClosingReasons();
    }

    public function down(): void
    {
        // Content is never removed.
    }
};
