<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->unsignedBigInteger('laratransfer_client_id')->nullable()->unique();
            $table->unsignedInteger('laratransfer_transfers')->nullable();
            $table->string('laratransfer_client_type', 20)->nullable();
            $table->timestamp('laratransfer_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['laratransfer_client_id', 'laratransfer_transfers', 'laratransfer_client_type', 'laratransfer_synced_at']);
        });
    }
};
