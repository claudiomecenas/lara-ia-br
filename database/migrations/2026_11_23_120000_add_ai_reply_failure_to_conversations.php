<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // Set by bela:watch-replies when the lead waits too long for the Bela; null = nothing to warn about.
            $table->timestamp('ai_reply_failed_at')->nullable()->index();
            // Last "Fazer a Bela responder" of the team.
            $table->timestamp('ai_reply_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropColumn(['ai_reply_failed_at', 'ai_reply_requested_at']);
        });
    }
};
