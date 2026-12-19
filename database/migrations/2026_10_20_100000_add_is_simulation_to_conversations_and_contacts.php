<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Conversa criada pelo simulador da Bela; some de toda consulta pelo escopo global NotSimulated.
            $table->boolean('is_simulation')->default(false)->index()->after('contact_context');
        });

        Schema::table('contacts', function (Blueprint $table) {
            // Contato sintético do simulador (telefone da faixa +55119…); fora da tela de Contatos.
            $table->boolean('is_simulation')->default(false)->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['is_simulation']);
            $table->dropColumn('is_simulation');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('is_simulation');
        });
    }
};
