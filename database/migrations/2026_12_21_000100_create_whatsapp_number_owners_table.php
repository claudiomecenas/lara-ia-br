<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Central table: which company owns each WhatsApp number id of Meta. One id appears at most once, so two
     * companies can never register the same number; the unique index decides a race between them.
     */
    public function up(): void
    {
        Schema::create('whatsapp_number_owners', function (Blueprint $table) {
            $table->id();
            $table->string('phone_number_id', 40)->unique();
            $table->string('tenant_id');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_number_owners');
    }
};
