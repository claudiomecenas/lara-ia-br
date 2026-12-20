<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quick_messages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 80)->unique();
            // Opcional quando a mensagem tem imagem.
            $table->text('body')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // A lista ordenada de caminhos das imagens no disco s3.
            $table->json('images')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quick_messages');
    }
};
