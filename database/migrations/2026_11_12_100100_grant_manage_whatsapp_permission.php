<?php

use App\Support\InitialContent;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * A permissão "gerenciar_whatsapp" (Números do WhatsApp e Mensagens de retomada) para as
     * instalações que já têm os papéis.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return; // the suite proves InitialContent directly and needs empty tables
        }

        app(InitialContent::class)->installWhatsappPermission();
    }

    public function down(): void
    {
        // A permissão fica: tirá-la é decisão de quem administra os papéis.
    }
};
