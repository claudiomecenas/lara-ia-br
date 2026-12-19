<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quick_messages', function (Blueprint $table) {
            $table->json('images')->nullable()->after('body');
            $table->text('body')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('quick_messages', function (Blueprint $table) {
            $table->dropColumn('images');
            $table->text('body')->nullable(false)->change();
        });
    }
};
