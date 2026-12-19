<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The place, in the team view of the board, of the two columns that are not a person: the
 * unassigned one and the AI's. The people keep theirs in `users.board_position`; the numbers
 * share one sequence. Empty until someone drags a column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_board_columns', function (Blueprint $table) {
            $table->string('key', 20)->primary();
            $table->unsignedInteger('position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_board_columns');
    }
};
