<?php

use App\Actions\Ai\AiSettingsActionNotAllowed;
use App\Actions\Ai\TurnAiOn;
use App\Enums\AiFunction;
use App\Models\Setting;
use App\Models\Stage;
use App\Support\TenantSettings;

beforeEach(function () {
    turnAiOff();
    useAiConfiguration(['segment' => 'outro-segmento', 'companyText' => 'Pizzaria Inventada', 'functions' => [AiFunction::Sale]]);
    useWhatsappToken();
    $this->stage = Stage::factory()->handledByAi()->create();
});

it('turns the AI on when nothing is missing', function () {
    app(TurnAiOn::class)->handle();

    expect(TenantSettings::aiConfiguration()->enabled)->toBeTrue();
});

it('refuses to turn on while something is missing, saying what', function (Closure $takeAway, string $field, string $message) {
    $takeAway();

    try {
        app(TurnAiOn::class)->handle();
        $this->fail('Ligar deveria ter sido recusado.');
    } catch (AiSettingsActionNotAllowed $refusal) {
        expect($refusal->field)->toBe($field)
            ->and($refusal->getMessage())->toBe($message);
    }

    expect(TenantSettings::aiConfiguration()->enabled)->toBeFalse();
})->with([
    'no segment' => [fn () => useAiConfiguration(['segment' => null]), 'segment', 'Escolha o segmento da empresa antes de ligar a IA.'],
    'segment that left the catalog' => [fn () => useAiConfiguration(['segment' => 'segmento-que-saiu']), 'segment', 'Escolha o segmento da empresa antes de ligar a IA.'],
    'no text' => [fn () => useAiConfiguration(['companyText' => '']), 'companyText', 'Escreva o texto da empresa antes de ligar a IA.'],
    'no function' => [fn () => useAiConfiguration(['functions' => []]), 'functions', 'Ligue ao menos uma função (SDR ou venda) antes de ligar a IA.'],
    'only a function that does not exist yet' => [fn () => useAiConfiguration(['functions' => [AiFunction::Scheduling]]), 'functions', 'Ligue ao menos uma função (SDR ou venda) antes de ligar a IA.'],
    'no WhatsApp token' => [fn () => Setting::query()->where('key', TenantSettings::WHATSAPP_ACCESS_TOKEN)->delete(), 'whatsapp', 'Grave as credenciais em Configurações → WhatsApp antes de ligar a IA.'],
    'no stage of the AI' => [fn () => Stage::query()->update(['handled_by_ai' => false]), 'aiStage', 'Marque uma etapa ativa como atendida pela IA antes de ligar a IA.'],
    'inactive stage of the AI' => [fn () => Stage::query()->update(['is_active' => false]), 'aiStage', 'Marque uma etapa ativa como atendida pela IA antes de ligar a IA.'],
]);
