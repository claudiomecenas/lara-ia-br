<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            // Modelos aprovados na Meta para retomar o contato fora da janela de 24 horas.
            $table->id();
            $table->foreignId('whatsapp_number_id')->constrained('whatsapp_numbers')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('language', 10)->default('pt_BR');
            $table->text('body');
            $table->boolean('uses_contact_name')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // O texto usa {{2}}: o primeiro nome de quem envia a mensagem.
            $table->boolean('uses_attendant_name')->default(false);
            // Categoria do modelo na Meta (utility ou marketing): define o preço da mensagem.
            $table->string('category', 20)->default('utility');

            $table->unique(['whatsapp_number_id', 'name', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
    }
};
