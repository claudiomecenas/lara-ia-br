<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_name')->nullable();
            $table->text('body');
            $table->timestamps();
            $table->string('kind', 20)->default('text');
            $table->string('wamid', 100)->nullable()->unique();
            $table->string('media_path')->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->json('meta')->nullable();
            // pending, sent, delivered, read ou failed; nulo para o que não é envio pelo painel.
            $table->string('delivery_status', 20)->nullable();
            $table->string('delivery_error', 500)->nullable();
            // Número pelo qual a mensagem do cliente chegou: a janela de 24 horas da Meta é por número.
            $table->foreignId('whatsapp_number_id')->nullable()->constrained('whatsapp_numbers')->nullOnDelete();
            // A mensagem citada na resposta.
            $table->foreignId('reply_to_message_id')->nullable()->index()->constrained('messages')->nullOnDelete();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
