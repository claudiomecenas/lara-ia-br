<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Preferências do quadro da pessoa: {"view": "team", "team_sort": "recent"}.
            // Chave ausente = padrão (visão "Por etapas", ordem "Espera por resposta").
            $table->json('board_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('board_settings');
        });
    }
};
