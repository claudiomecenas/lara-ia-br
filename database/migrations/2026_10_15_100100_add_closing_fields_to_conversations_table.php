<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('closing_reason_id')->nullable()->after('closed_at')->constrained()->restrictOnDelete();
            $table->text('summary')->nullable()->after('closing_reason_id');
            $table->foreignId('closed_by_user_id')->nullable()->after('summary')->constrained('users')->nullOnDelete();
            $table->index(['contact_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['contact_id', 'opened_at']);
            $table->dropConstrainedForeignId('closed_by_user_id');
            $table->dropColumn('summary');
            $table->dropConstrainedForeignId('closing_reason_id');
        });
    }
};
