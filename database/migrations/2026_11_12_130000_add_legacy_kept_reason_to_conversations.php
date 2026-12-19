<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Por que um atendimento aberto no JetSales ficou no legado na virada (o contato já tinha conversa
            // aberta, ou outro atendimento mais recente foi ao quadro). Preenchido, ele não é levado depois.
            $table->string('legacy_kept_reason', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('legacy_kept_reason');
        });
    }
};
