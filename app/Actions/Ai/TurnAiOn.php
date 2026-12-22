<?php

namespace App\Actions\Ai;

use App\Enums\AiFunction;
use App\Models\Stage;
use App\Support\Ai\SegmentCatalog;
use App\Support\TenantSettings;

/**
 * Turns on the AI of the started company, once it has everything it needs to answer real leads. The simulator
 * asks for none of it. Who may call it is decided by the policy, in the page.
 */
class TurnAiOn
{
    public const string WHATSAPP = 'whatsapp';

    public const string AI_STAGE = 'aiStage';

    /**
     * @throws AiSettingsActionNotAllowed with the first thing missing; the AI stays off
     */
    public function handle(): void
    {
        $configuration = TenantSettings::aiConfiguration();

        if ($configuration->segment === null || SegmentCatalog::find($configuration->segment) === null) {
            throw new AiSettingsActionNotAllowed('Escolha o segmento da empresa antes de ligar a IA.', 'segment');
        }

        if ($configuration->companyText === '') {
            throw new AiSettingsActionNotAllowed('Escreva o texto da empresa antes de ligar a IA.', 'companyText');
        }

        if (! array_any($configuration->functions, fn (AiFunction $function): bool => $function->isAvailable())) {
            throw new AiSettingsActionNotAllowed('Ligue ao menos uma função (SDR ou venda) antes de ligar a IA.', 'functions');
        }

        if (TenantSettings::whatsappToken() === null) {
            throw new AiSettingsActionNotAllowed('Grave as credenciais em Configurações → WhatsApp antes de ligar a IA.', self::WHATSAPP);
        }

        if (Stage::aiStage() === null) {
            throw new AiSettingsActionNotAllowed('Marque uma etapa ativa como atendida pela IA antes de ligar a IA.', self::AI_STAGE);
        }

        TenantSettings::setAiEnabled(true);
    }
}
