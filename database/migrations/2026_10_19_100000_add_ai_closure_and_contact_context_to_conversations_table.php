<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Conversa fechada pela Bela (sem atendente); fica sinalizada até alguém revisar.
            $table->boolean('closed_by_ai')->default(false)->after('closed_by_user_id');
            $table->timestamp('ai_closure_reviewed_at')->nullable()->after('closed_by_ai');
            // Contexto do contato vindo do LaraTransfer (transfers anteriores), guardado para a Bela e a equipe.
            $table->json('contact_context')->nullable()->after('ai_closure_reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['closed_by_ai', 'ai_closure_reviewed_at', 'contact_context']);
        });
    }
};
