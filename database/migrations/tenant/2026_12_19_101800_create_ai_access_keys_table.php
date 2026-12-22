<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_access_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->index()->constrained()->cascadeOnDelete();
            // SHA-256 da chave: a chave em claro só existe no corpo do acionamento do n8n.
            $table->char('key_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            // A resposta da IA gravada com esta chave; cada chave grava no máximo uma.
            $table->foreignId('recorded_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_access_keys');
    }
};
