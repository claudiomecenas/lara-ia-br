<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Atendimento importado do JetSales; some de toda consulta pelo escopo global NotLegacy.
            $table->boolean('is_legacy')->default(false)->index();
            $table->unsignedBigInteger('jetsales_ticket_id')->nullable()->unique();
            // open, pending ou closed, como estava no último backup importado.
            $table->string('jetsales_status', 20)->nullable();
            $table->jsonb('jetsales_data')->nullable();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->uuid('jetsales_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['jetsales_id']);
            $table->dropColumn('jetsales_id');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['jetsales_ticket_id']);
            $table->dropIndex(['is_legacy']);
            $table->dropColumn(['is_legacy', 'jetsales_ticket_id', 'jetsales_status', 'jetsales_data']);
        });
    }
};
