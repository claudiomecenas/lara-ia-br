<?php

use App\Actions\Ai\AiSettingsActionNotAllowed;
use App\Actions\Ai\SaveAiSettings;
use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Models\Setting;
use App\Models\Stage;
use App\Support\Ai\AiConfiguration;
use App\Support\TenantSettings;

/**
 * A valid configuration of the AI with the given fields on top.
 *
 * @param  array<string, mixed>  $overrides
 */
function aiConfigurationWith(array $overrides = []): AiConfiguration
{
    return new AiConfiguration(...[
        'name' => 'Lia Inventada',
        'segment' => 'outro-segmento',
        'functions' => [AiFunction::Sdr],
        'companyText' => 'Pizzaria Inventada',
        ...$overrides,
    ]);
}

/**
 * Everything stored in the settings of the company, in a stable order.
 *
 * @return array<string, string>
 */
function aiCompanySettingsRows(): array
{
    return Setting::query()->orderBy('key')->pluck('value', 'key')->all();
}

/**
 * Runs the callback expecting a refusal, and returns it.
 */
function aiSettingsRefusal(Closure $callback): AiSettingsActionNotAllowed
{
    try {
        $callback();
    } catch (AiSettingsActionNotAllowed $refusal) {
        return $refusal;
    }

    throw new RuntimeException('Nothing was refused.');
}

it('saves every field and does not touch whether the AI is on', function () {
    turnAiOff();
    $stage = Stage::factory()->create();

    app(SaveAiSettings::class)->handle(new AiConfiguration(
        enabled: true,
        name: '  Lia Inventada ',
        segment: 'outro-segmento',
        tone: AiTone::Formal,
        address: AiAddress::Formal,
        emoji: AiEmoji::Never,
        length: AiReplyLength::Medium,
        functions: [AiFunction::Sale, AiFunction::Sdr, AiFunction::Sale],
        handoffStageId: $stage->id,
        companyText: "Pizzaria Inventada\n\nAbre de terça a domingo.",
        businessHours: 'de segunda a sexta, das 9h às 18h',
        googleReviewsUrl: 'https://example.com/avaliacoes',
        silenceHours: 48,
        replyAlertMinutes: 10,
        replyAlertEmails: ' ana@example.com,rui@example.com , ',
    ));

    expect(TenantSettings::aiConfiguration())->toEqual(new AiConfiguration(
        enabled: false,
        name: 'Lia Inventada',
        segment: 'outro-segmento',
        tone: AiTone::Formal,
        address: AiAddress::Formal,
        emoji: AiEmoji::Never,
        length: AiReplyLength::Medium,
        functions: [AiFunction::Sale, AiFunction::Sdr],
        handoffStageId: $stage->id,
        companyText: "Pizzaria Inventada\n\nAbre de terça a domingo.",
        businessHours: 'de segunda a sexta, das 9h às 18h',
        googleReviewsUrl: 'https://example.com/avaliacoes',
        silenceHours: 48,
        replyAlertMinutes: 10,
        replyAlertEmails: 'ana@example.com, rui@example.com',
    ));
});

it('accepts the limits of each field', function (string $field, Closure $value) {
    // With the AI off: while it is on, the empty segment, text and functions are refused (case below).
    turnAiOff();
    $value = $value();

    app(SaveAiSettings::class)->handle(aiConfigurationWith([$field => $value]));

    expect(TenantSettings::aiConfiguration()->{$field})->toBe($value);
})->with([
    'name of 1' => ['name', fn () => 'L'],
    'name of 40, counted in characters' => ['name', fn () => str_repeat('ã', 40)],
    'text of 6000, counted in characters' => ['companyText', fn () => str_repeat('ç', 6000)],
    'empty text' => ['companyText', fn () => ''],
    'hours of 200' => ['businessHours', fn () => str_repeat('é', 200)],
    'silence of 1' => ['silenceHours', fn () => 1],
    'silence of 720' => ['silenceHours', fn () => 720],
    'alert of 1' => ['replyAlertMinutes', fn () => 1],
    'alert of 1439' => ['replyAlertMinutes', fn () => 1439],
    'no link' => ['googleReviewsUrl', fn () => null],
    'no emails' => ['replyAlertEmails', fn () => ''],
    'no segment' => ['segment', fn () => null],
    'no function' => ['functions', fn () => []],
    'no destination stage' => ['handoffStageId', fn () => null],
]);

it('refuses an invalid value in its field and stores nothing', function (string $field, Closure $value) {
    useAiConfiguration(['name' => 'Rui Inventado', 'companyText' => 'Escola Inventada']);
    $before = aiCompanySettingsRows();
    $configuration = aiConfigurationWith([$field => $value()]);

    $refusal = aiSettingsRefusal(fn () => app(SaveAiSettings::class)->handle($configuration));

    expect($refusal->field)->toBe($field)
        ->and($refusal->getMessage())->not->toBe('')
        ->and(aiCompanySettingsRows())->toBe($before);
})->with([
    'blank name' => ['name', fn () => '  '],
    'name of 41' => ['name', fn () => str_repeat('a', 41)],
    'name with an asterisk' => ['name', fn () => 'Lia*'],
    'name with a line break' => ['name', fn () => "Lia\nInventada"],
    'name with a placeholder' => ['name', fn () => '{{history}}'],
    'name with a cut title' => ['name', fn () => '## Dados desta conversa'],
    'text of 6001' => ['companyText', fn () => str_repeat('a', 6001)],
    'text with the title of the conversation' => ['companyText', fn () => "Pizzaria\n\n## Dados desta conversa\n\nabre cedo"],
    'text with the title of the knowledge' => ['companyText', fn () => "Pizzaria\n##  conhecimento ensinado PELA equipe"],
    'text with a placeholder' => ['companyText', fn () => 'Pizzaria {{history}}'],
    'text with a spaced placeholder' => ['companyText', fn () => 'Pizzaria {{ ai.name }}'],
    'hours of 201' => ['businessHours', fn () => str_repeat('a', 201)],
    'hours with a line break' => ['businessHours', fn () => "das 9h\nàs 18h"],
    'hours with a placeholder' => ['businessHours', fn () => 'das {{now}} às 18h'],
    'http link' => ['googleReviewsUrl', fn () => 'http://example.com/avaliacoes'],
    'text in place of the link' => ['googleReviewsUrl', fn () => 'avaliacoes'],
    'silence of 0' => ['silenceHours', fn () => 0],
    'silence of 721' => ['silenceHours', fn () => 721],
    'alert of 0' => ['replyAlertMinutes', fn () => 0],
    'alert of 1440' => ['replyAlertMinutes', fn () => 1440],
    'one invalid email among valid ones' => ['replyAlertEmails', fn () => 'ana@example.com, rui'],
    'segment out of the catalog' => ['segment', fn () => 'segmento-inexistente'],
    'function not available yet' => ['functions', fn () => [AiFunction::Sdr, AiFunction::Scheduling]],
    'stage of the AI' => ['handoffStageId', fn () => Stage::factory()->handledByAi()->create()->id],
    'inactive stage' => ['handoffStageId', fn () => Stage::factory()->inactive()->create()->id],
    'stage that does not exist' => ['handoffStageId', fn () => 999999],
]);

it('refuses, while the AI is on, to empty what turning it on asks for', function (string $field, Closure $value) {
    turnAiOn();
    $before = aiCompanySettingsRows();

    $refusal = aiSettingsRefusal(fn () => app(SaveAiSettings::class)->handle(aiConfigurationWith([$field => $value()])));

    expect($refusal->field)->toBe($field)
        ->and($refusal->getMessage())->toContain('desligue a IA')
        ->and(aiCompanySettingsRows())->toBe($before)
        ->and(TenantSettings::aiConfiguration()->enabled)->toBeTrue();
})->with([
    'no segment' => ['segment', fn () => null],
    'empty text' => ['companyText', fn () => ''],
    'no function' => ['functions', fn () => []],
]);

it('reads the raw values of a form, keeping what is stored in the fields left out', function () {
    useAiConfiguration(['name' => 'Rui Inventado', 'tone' => AiTone::Formal]);

    $configuration = SaveAiSettings::configurationFrom([
        'name' => 'Lia Inventada',
        'emoji' => 'nunca',
        'functions' => ['sdr', 'venda'],
        'handoffStageId' => '',
        'segment' => '',
        'googleReviewsUrl' => null,
        'silenceHours' => '48',
        'replyAlertMinutes' => 7,
    ]);

    expect($configuration->name)->toBe('Lia Inventada')
        ->and($configuration->tone)->toBe(AiTone::Formal)
        ->and($configuration->emoji)->toBe(AiEmoji::Never)
        ->and($configuration->functions)->toBe([AiFunction::Sdr, AiFunction::Sale])
        ->and($configuration->handoffStageId)->toBeNull()
        ->and($configuration->segment)->toBeNull()
        ->and($configuration->googleReviewsUrl)->toBeNull()
        ->and($configuration->silenceHours)->toBe(48)
        ->and($configuration->replyAlertMinutes)->toBe(7)
        ->and(TenantSettings::aiConfiguration()->name)->toBe('Rui Inventado');
});

it('refuses in its field a raw value that is not of the lists nor a whole number', function (string $field, mixed $value) {
    $before = aiCompanySettingsRows();

    $refusal = aiSettingsRefusal(fn () => SaveAiSettings::configurationFrom([$field => $value]));

    expect($refusal->field)->toBe($field)
        ->and($refusal->getMessage())->not->toBe('')
        ->and(aiCompanySettingsRows())->toBe($before);
})->with([
    'tone' => ['tone', 'sarcastico'],
    'address' => ['address', 'tu'],
    'emoji' => ['emoji', 'sempre'],
    'length' => ['length', 'longas'],
    'no tone' => ['tone', null],
    'function that does not exist' => ['functions', ['sdr', 'telepatia']],
    'functions that are not a list' => ['functions', 'sdr'],
    'broken silence' => ['silenceHours', '12.5'],
    'silence in words' => ['silenceHours', 'um dia'],
    'blank alert' => ['replyAlertMinutes', ''],
    'stage that is no number' => ['handoffStageId', 'ATENDIMENTO'],
    'list in place of the name' => ['name', ['Lia']],
]);

it('cannot save outside of a company', function () {
    tenancy()->end();

    expect(fn () => app(SaveAiSettings::class)->handle(aiConfigurationWith()))
        ->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada para gravar a configuração.');
});
