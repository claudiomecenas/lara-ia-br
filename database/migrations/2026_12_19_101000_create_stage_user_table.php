<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_user', function (Blueprint $table) {
            $table->foreignId('stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->primary(['stage_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_user');
    }
};
