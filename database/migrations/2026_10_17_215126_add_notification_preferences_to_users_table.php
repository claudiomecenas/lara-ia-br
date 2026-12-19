<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Alert preferences, chosen by each user on the profile page.
            $table->string('notify_scope')->default('mine');
            $table->boolean('sound_enabled')->default(true);
            $table->boolean('browser_notifications_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['notify_scope', 'sound_enabled', 'browser_notifications_enabled']);
        });
    }
};
