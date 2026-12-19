<?php

use App\Support\WhatsappBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Números do WhatsApp da empresa (Cloud API da Meta). São dados: o dono cadastra pela tela.
        Schema::create('whatsapp_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->string('phone', 20)->unique();
            $table->string('phone_number_id', 40)->unique();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Modelos aprovados na Meta para retomar o contato fora da janela de 24 horas.
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_number_id')->constrained('whatsapp_numbers')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('language', 10)->default('pt_BR');
            $table->text('body');
            $table->boolean('uses_contact_name')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['whatsapp_number_id', 'name', 'language']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            // Número pelo qual o cliente escreveu por último; nulo = a conversa sai pelo número padrão.
            $table->foreignId('whatsapp_number_id')->nullable()->constrained('whatsapp_numbers')->nullOnDelete();
            // Última mensagem do cliente: base da janela de 24 horas da Meta.
            $table->timestamp('last_inbound_at')->nullable();
        });

        Schema::table('contacts', function (Blueprint $table) {
            // Identificador do contato na Meta, como veio no `from` da última mensagem recebida.
            $table->string('wa_id', 20)->nullable();
        });

        Schema::table('messages', function (Blueprint $table) {
            // pending, sent, delivered, read ou failed; nulo para o que não é envio pelo painel.
            $table->string('delivery_status', 20)->nullable();
            $table->string('delivery_error', 500)->nullable();
        });

        if (app()->runningUnitTests()) {
            return; // the suite proves WhatsappBackfill directly and needs empty tables
        }

        WhatsappBackfill::lastInboundAt();
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['delivery_status', 'delivery_error']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('wa_id');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_number_id');
            $table->dropColumn('last_inbound_at');
        });

        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('whatsapp_numbers');
    }
};
