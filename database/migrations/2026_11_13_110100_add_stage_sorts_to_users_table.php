<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Ordem dos cartões que a pessoa escolheu em cada etapa do quadro: {"<id da etapa>": "recent" | "manual"}.
            // Etapa ausente = "Espera por resposta".
            $table->json('stage_sorts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('stage_sorts');
        });
    }
};
