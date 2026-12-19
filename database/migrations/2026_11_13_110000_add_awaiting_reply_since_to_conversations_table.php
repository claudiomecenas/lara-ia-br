<?php

use App\Support\AwaitingReplyBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Desde quando o cliente espera resposta da equipe; nulo quando ninguém espera. Ordena o quadro.
            $table->timestamp('awaiting_reply_since')->nullable();
        });

        if (app()->runningUnitTests()) {
            return; // the suite proves AwaitingReplyBackfill directly
        }

        AwaitingReplyBackfill::run();
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('awaiting_reply_since');
        });
    }
};
