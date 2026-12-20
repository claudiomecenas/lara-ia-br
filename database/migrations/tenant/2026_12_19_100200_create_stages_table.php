<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('color', 7);
            $table->unsignedInteger('position')->default(0)->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // Etapa atendida pela IA: a conversa nasce nela e a equipe só assume ou recebe a entrega.
            $table->boolean('handled_by_ai')->default(false);
            // Etapa que recebe as conversas que saem da IA (entrega ou alguém assumindo).
            $table->boolean('receives_ai_handoff')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stages');
    }
};
