<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone', 20)->unique();
            $table->timestamps();
            // Contato sintético do simulador da IA; fora da tela de Contatos.
            $table->boolean('is_simulation')->default(false);
            // O e-mail principal; a lista completa fica em contact_emails.
            $table->string('email', 255)->nullable();
            $table->char('uf', 2)->nullable()->index();
            $table->string('source', 20)->default('manual')->index();
            $table->softDeletes();
            // Identificador do contato na Meta, como veio no `from` da última mensagem recebida.
            $table->string('wa_id', 20)->nullable();
            $table->string('city', 120)->nullable();
            $table->boolean('uf_is_manual')->default(false);
            $table->string('person_type', 20)->nullable();
            $table->date('birthday')->nullable();
            $table->string('marketing_consent', 20)->default('unknown');
            $table->timestamp('marketing_consent_at')->nullable();
            // Mensagens recebidas antes deste instante não contam para a janela de 24 horas (troca de telefone, união).
            $table->timestamp('inbound_cutoff_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
