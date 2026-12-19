<?php

use App\Support\InitialContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks the stage that receives the conversations leaving the AI (handoff or take-over), so the
     * destination no longer depends on the board order. ATENDIMENTO gets the mark.
     */
    public function up(): void
    {
        Schema::table('stages', function (Blueprint $table): void {
            $table->boolean('receives_ai_handoff')->default(false)->after('handled_by_ai');
        });

        if (app()->runningUnitTests()) {
            return; // the suite proves InitialContent directly and needs empty tables
        }

        app(InitialContent::class)->installAiHandoffStage();
    }

    public function down(): void
    {
        Schema::table('stages', function (Blueprint $table): void {
            $table->dropColumn('receives_ai_handoff');
        });
    }
};
