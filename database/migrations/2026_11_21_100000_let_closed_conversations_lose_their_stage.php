<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A stage can be deleted when every conversation in it is closed: those stay in the history
 * without a stage. An open conversation always has one; the database itself refuses the rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign(['stage_id']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('stage_id')->nullable()->change();
            $table->foreign('stage_id')->references('id')->on('stages')->nullOnDelete();
        });

        DB::statement('alter table conversations add constraint conversations_open_has_stage check (stage_id is not null or closed_at is not null)');
    }

    /**
     * The column stays nullable: conversations may already be without a stage.
     */
    public function down(): void
    {
        DB::statement('alter table conversations drop constraint conversations_open_has_stage');

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign(['stage_id']);
            $table->foreign('stage_id')->references('id')->on('stages')->restrictOnDelete();
        });
    }
};
