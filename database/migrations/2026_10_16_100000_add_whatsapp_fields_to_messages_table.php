<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('kind', 20)->default('text')->after('type');
            $table->string('wamid', 100)->nullable()->unique()->after('body');
            $table->string('media_path')->nullable()->after('wamid');
            $table->string('media_mime', 100)->nullable()->after('media_path');
            $table->json('meta')->nullable()->after('media_mime');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['wamid']);
            $table->dropColumn(['kind', 'wamid', 'media_path', 'media_mime', 'meta']);
        });
    }
};
