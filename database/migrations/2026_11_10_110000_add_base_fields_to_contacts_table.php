<?php

use App\Support\ContactBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('email', 255)->nullable();
            $table->char('uf', 2)->nullable()->index();
            $table->string('source', 20)->default('manual')->index();
            $table->unsignedBigInteger('jetsales_id')->nullable()->unique();
            $table->jsonb('jetsales_data')->nullable();
            $table->softDeletes();
        });

        ContactBackfill::run();
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['email', 'uf', 'source', 'jetsales_id', 'jetsales_data', 'deleted_at']);
        });
    }
};
