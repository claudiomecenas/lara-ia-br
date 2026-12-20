<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
            // Alert preferences, chosen by each user on the profile page.
            $table->string('notify_scope')->default('mine');
            $table->boolean('sound_enabled')->default(true);
            $table->boolean('browser_notifications_enabled')->default(true);
            // Card order chosen per board stage: {"<stage id>": "recent" | "manual"}; absent = waiting for reply.
            $table->json('stage_sorts')->nullable();
            // Board preferences: {"view": "team", "team_sort": "recent"}; absent key = default.
            $table->json('board_settings')->nullable();
            // The person's column in the team board; null until someone reorders the columns.
            $table->unsignedInteger('board_position')->nullable();
            // The last emojis the person used in the chat, newest first.
            $table->json('recent_emojis')->nullable();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
