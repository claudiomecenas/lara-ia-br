<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            // Nulo só em conversa fechada cuja etapa foi excluída (ver a restrição abaixo).
            $table->foreignId('stage_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('last_message_preview', 255)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->foreignId('closing_reason_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('summary')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Quando a IA entregou a conversa à equipe; limpo quando alguém assume ou ela fecha.
            $table->timestamp('handed_off_at')->nullable();
            // Conversa fechada pela IA (sem atendente); fica sinalizada até alguém revisar.
            $table->boolean('closed_by_ai')->default(false);
            $table->timestamp('ai_closure_reviewed_at')->nullable();
            // Conversa criada pelo simulador da IA; some de toda consulta pelo escopo global NotSimulated.
            $table->boolean('is_simulation')->default(false)->index();
            // Número pelo qual o cliente escreveu por último; nulo = a conversa sai pelo número padrão.
            $table->foreignId('whatsapp_number_id')->nullable()->constrained('whatsapp_numbers')->nullOnDelete();
            // Última mensagem do cliente: base da janela de 24 horas da Meta.
            $table->timestamp('last_inbound_at')->nullable();
            // Desde quando o cliente espera resposta da equipe; nulo quando ninguém espera. Ordena o quadro.
            $table->timestamp('awaiting_reply_since')->nullable();
            // Cartão fixado no topo da coluna do quadro, para o time todo; só quem fixou desafixa.
            $table->timestamp('pinned_at')->nullable();
            $table->foreignId('pinned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Marcado pela vigia quando o lead espera a IA por tempo demais; nulo = nada a avisar.
            $table->timestamp('ai_reply_failed_at')->nullable()->index();
            // Último "Fazer a IA responder" da equipe.
            $table->timestamp('ai_reply_requested_at')->nullable();

            $table->index(['stage_id', 'position']);
            $table->index(['contact_id', 'opened_at']);
        });

        // Conversa aberta sempre tem etapa; só a fechada pode ficar sem.
        DB::statement('alter table conversations add constraint conversations_open_has_stage check (stage_id is not null or closed_at is not null)');
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
