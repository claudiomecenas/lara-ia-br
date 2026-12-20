<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('keywords', 300)->nullable();
            $table->text('content');
            $table->string('status', 20)->default('testing');
            $table->date('expires_on')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Um título por assunto, sem diferenciar maiúsculas.
        DB::statement('create unique index ai_knowledge_title_unique on ai_knowledge (lower(title))');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge');
    }
};
