<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Models\Setting;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\AiSettings;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;

/**
 * The defaults of RF-01, written by hand: they are the contract, not whatever the class says.
 *
 * @return array<string, mixed>
 */
function aiDefaults(): array
{
    return [
        'enabled' => false,
        'name' => 'IA',
        'segment' => null,
        'tone' => AiTone::ProfessionalFriendly,
        'address' => AiAddress::Informal,
        'emoji' => AiEmoji::Few,
        'length' => AiReplyLength::Short,
        'functions' => [],
        'handoffStageId' => null,
        'companyText' => '',
        'businessHours' => 'em horário comercial',
        'googleReviewsUrl' => null,
        'silenceHours' => 24,
        'replyAlertMinutes' => 5,
        'replyAlertEmails' => '',
    ];
}

it('has exactly the defaults while the company stored nothing', function () {
    expect(Setting::query()->where('key', 'like', 'ai\_%')->whereNot('key', 'ai_enabled')->count())->toBe(0);

    turnAiOff();

    expect(get_object_vars(TenantSettings::aiConfiguration()))->toBe(aiDefaults())
        ->and(get_object_vars(AiConfiguration::defaults()))->toBe(aiDefaults())
        ->and(AiSettings::name())->toBe('IA');
});

it('reads back each field as it was stored, leaving the others at the default', function (string $field, mixed $value) {
    turnAiOff();

    TenantSettings::setAiConfiguration(new AiConfiguration(...[$field => $value]));

    expect(get_object_vars(TenantSettings::aiConfiguration()))->toBe([...aiDefaults(), $field => $value])
        ->and(AiSettings::current())->toEqual(TenantSettings::aiConfiguration());
})->with([
    'name' => ['name', 'Lia Inventada'],
    'segment' => ['segment', 'outro-segmento'],
    'tone' => ['tone', AiTone::Relaxed],
    'address' => ['address', AiAddress::Formal],
    'emoji' => ['emoji', AiEmoji::Never],
    'length' => ['length', AiReplyLength::Medium],
    'functions' => ['functions', [AiFunction::Sale, AiFunction::Sdr]],
    'handoff stage' => ['handoffStageId', 7],
    'company text' => ['companyText', "Pizzaria Inventada\n\nMassa \"fina\" & forno à lenha 🍕"],
    'business hours' => ['businessHours', 'de segunda a sábado, das 8h às 20h'],
    'reviews link' => ['googleReviewsUrl', 'https://example.com/avaliacoes'],
    'silence hours' => ['silenceHours', 720],
    'alert minutes' => ['replyAlertMinutes', 1439],
    'alert emails' => ['replyAlertEmails', 'ana@example.com, bia@example.com'],
]);

it('replaces the stored values, also by nothing, in the same rows', function () {
    TenantSettings::setAiConfiguration(new AiConfiguration(name: 'Lia Inventada', segment: 'outro-segmento', handoffStageId: 7, googleReviewsUrl: 'https://example.com/avaliacoes'));
    $rows = Setting::query()->count();

    TenantSettings::setAiConfiguration(new AiConfiguration(name: 'Outra Inventada'));

    $configuration = TenantSettings::aiConfiguration();

    expect(Setting::query()->count())->toBe($rows)
        ->and($configuration->name)->toBe('Outra Inventada')
        ->and($configuration->segment)->toBeNull()
        ->and($configuration->handoffStageId)->toBeNull()
        ->and($configuration->googleReviewsUrl)->toBeNull();
});

it('turns the AI on and off apart from the rest of the configuration', function () {
    TenantSettings::setAiEnabled(true);
    TenantSettings::setAiConfiguration(new AiConfiguration(enabled: false, name: 'Lia Inventada'));

    expect(TenantSettings::aiConfiguration()->enabled)->toBeTrue()
        ->and(DB::table('settings')->where('key', 'ai_enabled')->value('value'))->toBe('1');

    TenantSettings::setAiEnabled(false);

    expect(TenantSettings::aiConfiguration()->enabled)->toBeFalse()
        ->and(AiSettings::name())->toBe('Lia Inventada');
});

it('counts a value it cannot read as the default', function (string $key, string $stored) {
    turnAiOff();
    Setting::query()->create(['key' => $key, 'value' => $stored]);

    expect(get_object_vars(TenantSettings::aiConfiguration()))->toBe(aiDefaults());
})->with([
    'style that is not JSON' => ['ai_style', '{tone: formal'],
    'style that is not an object' => ['ai_style', '"formal"'],
    'style with values out of the lists' => ['ai_style', '{"tone":"grosseiro","address":1,"emoji":null,"length":["curtas"]}'],
    'functions that are not JSON' => ['ai_functions', 'sdr'],
    'functions out of the list' => ['ai_functions', '["telepatia", 3, null]'],
    'blank name' => ['ai_name', '  '],
    'blank business hours' => ['ai_business_hours', ''],
    'silence hours that are not a number' => ['ai_silence_hours', 'um dia'],
    'silence hours below the minimum' => ['ai_silence_hours', '0'],
    'alert minutes above the maximum' => ['ai_reply_alert_minutes', '1440'],
    'handoff stage that is not a number' => ['ai_handoff_stage_id', 'ATENDIMENTO'],
]);

it('keeps the readable part of a style with one bad value', function () {
    Setting::query()->create(['key' => 'ai_style', 'value' => '{"tone":"formal","emoji":"muitos"}']);

    expect(TenantSettings::aiConfiguration()->tone)->toBe(AiTone::Formal)
        ->and(TenantSettings::aiConfiguration()->emoji)->toBe(AiEmoji::Few);
});

it('reads the whole configuration in one query', function () {
    DB::connection('tenant')->enableQueryLog();

    TenantSettings::aiConfiguration();

    expect(DB::connection('tenant')->getQueryLog())->toHaveCount(1);
});

it('reads the defaults and refuses to write outside of a company', function () {
    TenantSettings::setAiConfiguration(new AiConfiguration(name: 'Lia Inventada'));
    TenantSettings::setAiEnabled(true);

    tenancy()->end();

    $refusal = 'Nenhuma empresa iniciada para gravar a configuração.';

    expect(get_object_vars(TenantSettings::aiConfiguration()))->toBe(aiDefaults())
        ->and(AiSettings::name())->toBe('IA')
        ->and(fn () => TenantSettings::setAiConfiguration(AiConfiguration::defaults()))->toThrow(RuntimeException::class, $refusal)
        ->and(fn () => TenantSettings::setAiEnabled(true))->toThrow(RuntimeException::class, $refusal);
});

it('makes only SDR and sale available among the functions, each with a label', function () {
    $available = array_filter(AiFunction::cases(), fn (AiFunction $function): bool => $function->isAvailable());

    expect(array_column($available, 'value'))->toBe(['sdr', 'venda'])
        ->and(array_column(AiFunction::cases(), 'value'))->toBe(['sdr', 'venda', 'agendamento', 'follow_up', 'fechamento_gatilhos', 'pos_venda']);

    foreach ([...AiFunction::cases(), ...AiTone::cases(), ...AiAddress::cases(), ...AiEmoji::cases(), ...AiReplyLength::cases()] as $case) {
        expect($case->label())->not->toBe('');
    }
});
