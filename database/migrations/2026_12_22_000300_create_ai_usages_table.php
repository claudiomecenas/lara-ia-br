<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Central table: how much of the AI each company used in each month ("2026-12", in the timezone of the
     * company). The unique index is what lets a reply be added in one statement; each mark says the warning of
     * that threshold already went out in the month.
     */
    public function up(): void
    {
        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->char('month', 7);
            $table->unsignedInteger('messages')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->timestamp('warned_80_at')->nullable();
            $table->timestamp('warned_100_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'month']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
