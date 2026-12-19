<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained();
            // new: lead novo; client: cliente do LaraTransfer escolhido pelo telefone real.
            $table->string('mode');
            $table->string('phone')->nullable();
            $table->string('client_name')->nullable();
            // handoff, closed ou abandoned; null enquanto a simulação está aberta.
            $table->string('outcome')->nullable()->index();
            $table->string('closing_reason')->nullable();
            $table->unsignedSmallInteger('ai_messages')->default(0);
            // ok ou wrong, a avaliação de quem testou.
            $table->string('verdict')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulations');
    }
};
