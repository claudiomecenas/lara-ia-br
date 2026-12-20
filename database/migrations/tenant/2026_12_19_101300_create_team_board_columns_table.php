<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_board_columns', function (Blueprint $table) {
            // O lugar das colunas do quadro por time que não são pessoas.
            $table->string('key', 20)->primary();
            $table->unsignedInteger('position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_board_columns');
    }
};
