<?php

use App\Actions\Whatsapp\ImportMetaTemplates;
use App\Actions\Whatsapp\ListMetaTemplates;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Enums\WhatsappAccountFailure;
use App\Enums\WhatsappTemplateCategory;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\MetaTemplate;
use App\Support\MetaTemplateEligibility;
use App\Support\TenantSettings;
use Tests\Support\FakeWhatsappAccountApi;

/**
 * The templates of the invented account: two approved (one with {{1}} and a quick reply, one of marketing),
 * one pending, one refused and one approved with an image header.
 *
 * @return list<MetaTemplate>
 */
function accountMetaTemplates(): array
{
    return [
        new MetaTemplate('retomada_atendimento', 'pt_BR', 'UTILITY', 'APPROVED', [
            ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Atendimento'],
            ['type' => 'BODY', 'text' => 'Olá, {{1}}! Podemos continuar o seu atendimento?'],
            ['type' => 'FOOTER', 'text' => 'Equipe de atendimento'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Sim, pode continuar']]],
        ]),
        new MetaTemplate('novidades_semana', 'pt_BR', 'MARKETING', 'APPROVED', [
            ['type' => 'BODY', 'text' => 'Chegaram novidades na Loja Exemplo.'],
        ]),
        new MetaTemplate('aviso_pendente', 'pt_BR', 'UTILITY', 'PENDING', [
            ['type' => 'BODY', 'text' => 'Ainda em análise.'],
        ]),
        new MetaTemplate('aviso_recusado', 'pt_BR', 'UTILITY', 'REJECTED', [
            ['type' => 'BODY', 'text' => 'Recusado pela Meta.'],
        ]),
    ];
}

function imageHeaderMetaTemplate(): MetaTemplate
{
    return new MetaTemplate('promocao_imagem', 'pt_BR', 'MARKETING', 'APPROVED', [
        ['type' => 'HEADER', 'format' => 'IMAGE'],
        ['type' => 'BODY', 'text' => 'Veja a promoção da semana.'],
    ]);
}

it('lists only the approved templates, with name, language, category, body and the mark', function () {
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: accountMetaTemplates()));

    $templates = app(ListMetaTemplates::class)->handle();

    expect($templates)->toBe([
        [
            'key' => 'retomada_atendimento|pt_BR',
            'name' => 'retomada_atendimento',
            'language' => 'pt_BR',
            'category' => 'Utilidade',
            'body' => 'Olá, {{1}}! Podemos continuar o seu atendimento?',
            'mark' => ListMetaTemplates::REGISTRABLE,
            'reason' => null,
        ],
        [
            'key' => 'novidades_semana|pt_BR',
            'name' => 'novidades_semana',
            'language' => 'pt_BR',
            'category' => 'Marketing',
            'body' => 'Chegaram novidades na Loja Exemplo.',
            'mark' => ListMetaTemplates::REGISTRABLE,
            'reason' => null,
        ],
    ])->and($fake->reads)->toBe(1);
});

it('marks a template that cannot be registered with the reason', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: [imageHeaderMetaTemplate()]));

    $templates = app(ListMetaTemplates::class)->handle();

    expect($templates[0]['mark'])->toBe(ListMetaTemplates::NOT_REGISTRABLE)
        ->and($templates[0]['reason'])->toBe(MetaTemplateEligibility::MEDIA_HEADER);
});

it('creates the chosen template as Meta has it, tied to the chosen number', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: accountMetaTemplates()));
    $number = WhatsappNumber::factory()->create();

    $created = app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], $number->id);

    $template = WhatsappTemplate::query()->sole();

    expect($created)->toBe(1)
        ->and($template->whatsapp_number_id)->toBe($number->id)
        ->and($template->name)->toBe('retomada_atendimento')
        ->and($template->language)->toBe('pt_BR')
        ->and($template->category)->toBe(WhatsappTemplateCategory::Utility)
        ->and($template->body)->toBe('Olá, {{1}}! Podemos continuar o seu atendimento?')
        ->and($template->uses_contact_name)->toBeTrue()
        ->and($template->uses_attendant_name)->toBeFalse()
        ->and($template->is_active)->toBeTrue();
});

it('does not create a template that is not approved, did not come from Meta or cannot be registered', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: [...accountMetaTemplates(), imageHeaderMetaTemplate()]));
    $number = WhatsappNumber::factory()->create();

    $created = app(ImportMetaTemplates::class)->handle(['aviso_pendente|pt_BR', 'aviso_recusado|pt_BR', 'inventado|pt_BR', 'promocao_imagem|pt_BR'], $number->id);

    expect($created)->toBe(0)
        ->and(WhatsappTemplate::query()->count())->toBe(0);
});

it('marks the template already registered and does not create it again for the same number, name and language', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: accountMetaTemplates()));
    $number = WhatsappNumber::factory()->create();
    $other = WhatsappNumber::factory()->create();
    WhatsappTemplate::factory()->for($number, 'number')->create(['name' => 'retomada_atendimento', 'language' => 'pt_BR']);

    $marks = array_column(app(ListMetaTemplates::class)->handle(), 'mark', 'key');

    expect($marks['retomada_atendimento|pt_BR'])->toBe(ListMetaTemplates::REGISTERED);

    expect(app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], $number->id))->toBe(0)
        ->and(app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], $other->id))->toBe(1)
        ->and(WhatsappTemplate::query()->where('name', 'retomada_atendimento')->pluck('whatsapp_number_id')->sort()->values()->all())
        ->toBe([$number->id, $other->id]);
});

it('refuses a number that is not registered, without calling Meta', function () {
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: accountMetaTemplates()));

    expect(fn () => app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], 999999))
        ->toThrow(WhatsappActionNotAllowed::class, ImportMetaTemplates::UNKNOWN_NUMBER);

    expect($fake->reads)->toBe(0)
        ->and(WhatsappTemplate::query()->count())->toBe(0);
});

it('does not call Meta without the token and points to the settings screen', function () {
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: accountMetaTemplates()));
    $number = WhatsappNumber::factory()->create();

    expect(fn () => app(ListMetaTemplates::class)->handle())
        ->toThrow(WhatsappActionNotAllowed::class, 'Configurações → WhatsApp');
    expect(fn () => app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], $number->id))
        ->toThrow(WhatsappActionNotAllowed::class, 'Configurações → WhatsApp');

    expect($fake->reads)->toBe(0)
        ->and(WhatsappTemplate::query()->count())->toBe(0);
});

it('gives the reason of Meta and creates nothing when Meta fails', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::failing(WhatsappAccountFailure::AccessDenied, 'Detalhe da Meta 123'));
    $number = WhatsappNumber::factory()->create();

    expect(fn () => app(ListMetaTemplates::class)->handle())
        ->toThrow(WhatsappActionNotAllowed::class, WhatsappAccountFailure::AccessDenied->message());
    expect(fn () => app(ImportMetaTemplates::class)->handle(['retomada_atendimento|pt_BR'], $number->id))
        ->toThrow(WhatsappActionNotAllowed::class, WhatsappAccountFailure::AccessDenied->message());

    expect(WhatsappTemplate::query()->count())->toBe(0);
});
