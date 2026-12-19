<?php

use App\Support\ContactEmailBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('email', 255);
            $table->string('source', 20)->default('manual');
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alert', 20)->nullable();
            $table->foreignId('alert_conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['contact_id', 'email']);
            $table->index(['alert', 'reviewed_at']);
        });

        if (app()->runningUnitTests()) {
            return;
        }

        ContactEmailBackfill::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_emails');
    }
};
