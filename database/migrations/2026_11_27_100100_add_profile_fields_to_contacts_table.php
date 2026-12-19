<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('city', 120)->nullable();
            $table->boolean('uf_is_manual')->default(false);
            $table->string('person_type', 20)->nullable();
            $table->date('birthday')->nullable();
            $table->string('marketing_consent', 20)->default('unknown');
            $table->timestamp('marketing_consent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['city', 'uf_is_manual', 'person_type', 'birthday', 'marketing_consent', 'marketing_consent_at']);
        });
    }
};
