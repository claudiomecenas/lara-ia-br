<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table) {
            // O texto usa {{2}}: o primeiro nome de quem envia a mensagem.
            $table->boolean('uses_attendant_name')->default(false)->after('uses_contact_name');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->dropColumn('uses_attendant_name');
        });
    }
};
