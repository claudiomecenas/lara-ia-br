<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('inbound_cutoff_at')->nullable();
            $table->timestamp('laratransfer_phone_pending_at')->nullable();
            $table->string('laratransfer_phone_issue', 20)->nullable();
            $table->foreignId('laratransfer_phone_conflict_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('laratransfer_phone_conflict_contact_id');
            $table->dropColumn(['inbound_cutoff_at', 'laratransfer_phone_pending_at', 'laratransfer_phone_issue']);
        });
    }
};
