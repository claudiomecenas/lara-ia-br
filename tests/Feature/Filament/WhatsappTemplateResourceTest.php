<?php

use App\Actions\Whatsapp\ListMetaTemplates;
use App\Enums\UserRole;
use App\Enums\WhatsappAccountFailure;
use App\Enums\WhatsappTemplateCategory;
use App\Filament\Resources\WhatsappNumbers\Pages\ListWhatsappNumbers;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Filament\Resources\WhatsappTemplates\Pages\CreateWhatsappTemplate;
use App\Filament\Resources\WhatsappTemplates\Pages\EditWhatsappTemplate;
use App\Filament\Resources\WhatsappTemplates\Pages\ListWhatsappTemplates;
use App\Filament\Resources\WhatsappTemplates\Schemas\WhatsappTemplateForm;
use App\Filament\Resources\WhatsappTemplates\WhatsappTemplateResource;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\MetaTemplate;
use App\Support\MetaTemplateEligibility;
use Livewire\Livewire;
use Tests\Support\FakeWhatsappAccountApi;

use function Pest\Laravel\get;

it('lets only who manages WhatsApp reach the re-engagement messages', function (UserRole $role, bool $allowed) {
    loginAs($role);
    $template = WhatsappTemplate::factory()->create();

    $index = get(WhatsappTemplateResource::getUrl());
    $edit = get(WhatsappTemplateResource::getUrl('edit', ['record' => $template]));

    $allowed ? $index->assertOk() : $index->assertForbidden();
    $allowed ? $edit->assertOk() : $edit->assertForbidden();
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('lists the templates with their number', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create(['label' => 'Principal']);
    $template = WhatsappTemplate::factory()->for($number, 'number')->create(['name' => 'retomada_atendimento']);

    Livewire::test(ListWhatsappTemplates::class)
        ->assertCanSeeTableRecords([$template])
        ->assertSee('retomada_atendimento')
        ->assertSee('Principal');
});

it('registers a re-engagement message', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create();

    Livewire::test(CreateWhatsappTemplate::class)
        ->assertSee('aprovado no Gerenciador do WhatsApp')
        ->fillForm([
            'whatsapp_number_id' => $number->id,
            'name' => 'retomada_atendimento',
            'language' => 'pt_BR',
            'body' => 'Olá, {{1}}! Podemos continuar o seu atendimento?',
            'uses_contact_name' => true,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $template = WhatsappTemplate::query()->firstOrFail();

    expect($template->whatsapp_number_id)->toBe($number->id)
        ->and($template->uses_contact_name)->toBeTrue()
        ->and($template->language)->toBe('pt_BR');
});

it('validates the name, the variables of the text and the uniqueness per number', function (array $data, string $field) {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create();
    WhatsappTemplate::factory()->for($number, 'number')->create(['name' => 'ja_existe', 'language' => 'pt_BR']);

    Livewire::test(CreateWhatsappTemplate::class)
        ->fillForm([
            'whatsapp_number_id' => $number->id,
            'name' => 'retomada_nova',
            'language' => 'pt_BR',
            'body' => 'Olá! Podemos continuar?',
            'uses_contact_name' => false,
            'is_active' => true,
            ...$data,
        ])
        ->call('create')
        ->assertHasFormErrors([$field]);
})->with([
    'name with spaces and capitals' => [['name' => 'Retomada Atendimento'], 'name'],
    'same name and language on the number' => [['name' => 'ja_existe'], 'name'],
    'uses the name without the variable' => [['uses_contact_name' => true], 'body'],
    'has the variable without using the name' => [['body' => 'Olá, {{1}}!'], 'body'],
    'second variable without saying what it is' => [['body' => 'Olá, {{1}}! Sou {{2}}', 'uses_contact_name' => true], 'body'],
    'attendant name without its variable' => [['body' => 'Olá, {{1}}!', 'uses_contact_name' => true, 'uses_attendant_name' => true], 'body'],
    'attendant name without the contact name' => [['body' => 'Olá! Sou {{2}}', 'uses_attendant_name' => true], 'body'],
    'third variable' => [['body' => 'Olá, {{1}}! Sou {{2}}. Pedido {{3}}', 'uses_contact_name' => true, 'uses_attendant_name' => true], 'body'],
]);

it('edits a template keeping its own name valid', function () {
    loginAsAdministrator();
    $template = WhatsappTemplate::factory()->create(['name' => 'retomada_atendimento']);

    Livewire::test(EditWhatsappTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($template->fresh()->is_active)->toBeFalse();
});

it('registers a template with the contact name and the name of who sends it', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create();

    expect(WhatsappTemplateResource::getTitleCaseModelLabel())->toBe('modelo de mensagem')
        ->and(WhatsappTemplateResource::getNavigationLabel())->toBe('Modelos de mensagens')
        ->and(WhatsappTemplateResource::getUrl())->toEndWith('/modelos-de-mensagens');

    Livewire::test(CreateWhatsappTemplate::class)
        ->fillForm([
            'whatsapp_number_id' => $number->id,
            'name' => 'contato_basico',
            'language' => 'pt_BR',
            'body' => 'Olá {{1}}, tudo bem? Sou {{2}} da Loja Exemplo. Consegue falar comigo?',
            'uses_contact_name' => true,
            'uses_attendant_name' => true,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(WhatsappTemplate::query()->firstOrFail()->uses_attendant_name)->toBeTrue();
});

it('titles the WhatsApp registry lists with a capital letter', function () {
    loginAsAdministrator();

    Livewire::test(ListWhatsappTemplates::class)->assertSee('Modelos de mensagens')->assertDontSee('modelos de mensagens');
    Livewire::test(ListWhatsappNumbers::class)->assertSee('Números do WhatsApp')->assertDontSee('números do WhatsApp');

    expect(WhatsappTemplateResource::getTitleCasePluralModelLabel())->toBe('Modelos de mensagens')
        ->and(WhatsappNumberResource::getTitleCasePluralModelLabel())->toBe('Números do WhatsApp');
});

it('registers the category of a template and shows it in the list', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create();

    Livewire::test(CreateWhatsappTemplate::class)
        ->fillForm([
            'whatsapp_number_id' => $number->id,
            'name' => 'contato_basico',
            'language' => 'pt_BR',
            'category' => 'marketing',
            'body' => 'Olá! Consegue falar comigo?',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $template = WhatsappTemplate::query()->firstOrFail();
    $utility = WhatsappTemplate::factory()->create();

    expect($template->category)->toBe(WhatsappTemplateCategory::Marketing)
        ->and($utility->fresh()->category)->toBe(WhatsappTemplateCategory::Utility);

    Livewire::test(ListWhatsappTemplates::class)->assertSee('Marketing')->assertSee('Utilidade');
});

it('explains the templates without the phone prefix rule or an example number', function () {
    expect(WhatsappTemplateForm::HELP)->not->toContain('prefixo')
        ->and(preg_match('/\d{10,}/', WhatsappTemplateForm::HELP))->toBe(0);

    loginAsAdministrator();

    Livewire::test(CreateWhatsappTemplate::class)
        ->assertDontSee('prefixo');
});

it('saves a template whose name has no numeric prefix', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create();

    Livewire::test(CreateWhatsappTemplate::class)
        ->fillForm([
            'whatsapp_number_id' => $number->id,
            'name' => 'boas_vindas',
            'language' => 'pt_BR',
            'body' => 'Olá! Podemos continuar?',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(WhatsappTemplate::query()->where('name', 'boas_vindas')->exists())->toBeTrue();
});

/**
 * The approved templates of the invented account at Meta: one registrable and one with an image header.
 *
 * @return list<MetaTemplate>
 */
function resourceMetaTemplates(): array
{
    return [
        new MetaTemplate('retomada_atendimento', 'pt_BR', 'UTILITY', 'APPROVED', [
            ['type' => 'BODY', 'text' => 'Olá, {{1}}! Podemos continuar o seu atendimento?'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Sim, pode continuar']]],
        ]),
        new MetaTemplate('promocao_imagem', 'pt_BR', 'MARKETING', 'APPROVED', [
            ['type' => 'HEADER', 'format' => 'IMAGE'],
            ['type' => 'BODY', 'text' => 'Veja a promoção da semana.'],
        ]),
        new MetaTemplate('aviso_semanal', 'pt_BR', 'UTILITY', 'APPROVED', [
            ['type' => 'BODY', 'text' => 'Seu resumo da semana chegou.'],
        ]),
        new MetaTemplate('aviso_pendente', 'pt_BR', 'UTILITY', 'PENDING', [
            ['type' => 'BODY', 'text' => 'Ainda em análise.'],
        ]),
    ];
}

/**
 * Whether the checkbox of the given value is rendered disabled in the window of "Buscar da Meta".
 */
function templateCheckboxIsDisabled(string $html, string $value): bool
{
    preg_match('/<input[^>]*value="'.preg_quote($value, '/').'"[^>]*>/s', $html, $match);

    expect($match)->not->toBe([]);

    return str_contains($match[0], 'disabled');
}

it('offers "Buscar da Meta" beside "Criar" only to who manages WhatsApp', function (UserRole $role, bool $allowed) {
    loginAs($role);

    if (! $allowed) {
        get(WhatsappTemplateResource::getUrl())->assertForbidden()->assertDontSee('Buscar da Meta');

        return;
    }

    Livewire::test(ListWhatsappTemplates::class)
        ->assertActionVisible('fetchFromMeta')
        ->assertActionHasLabel('fetchFromMeta', 'Buscar da Meta')
        ->assertActionVisible('create');
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('shows one line per approved template of Meta with its data, marks and reasons', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: resourceMetaTemplates()));
    $number = WhatsappNumber::factory()->create(['label' => 'Principal']);
    WhatsappTemplate::factory()->for($number, 'number')->create(['name' => 'aviso_semanal', 'language' => 'pt_BR']);

    $component = Livewire::test(ListWhatsappTemplates::class)
        ->mountAction('fetchFromMeta')
        ->assertMountedActionModalSee(['retomada_atendimento', 'promocao_imagem', 'aviso_semanal', 'pt_BR', 'Utilidade', 'Marketing'])
        ->assertMountedActionModalSee(['Olá, {{1}}! Podemos continuar o seu atendimento?', 'Principal'])
        ->assertMountedActionModalSee([MetaTemplateEligibility::MEDIA_HEADER, ListMetaTemplates::ALREADY_REGISTERED])
        ->assertMountedActionModalDontSee('aviso_pendente');

    $modal = $component->getMountedActionModalHtml();

    expect(templateCheckboxIsDisabled($modal, 'retomada_atendimento|pt_BR'))->toBeFalse()
        ->and(templateCheckboxIsDisabled($modal, 'promocao_imagem|pt_BR'))->toBeTrue()
        ->and(templateCheckboxIsDisabled($modal, 'aviso_semanal|pt_BR'))->toBeTrue();
});

it('creates the chosen template for the chosen number, and Meta is only read', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: resourceMetaTemplates()));
    WhatsappNumber::factory()->default()->create(['label' => 'Principal']);
    $chosen = WhatsappNumber::factory()->create(['label' => 'Campanhas']);

    Livewire::test(ListWhatsappTemplates::class)
        ->callAction('fetchFromMeta', data: ['templates' => ['retomada_atendimento|pt_BR'], 'whatsapp_number_id' => $chosen->id])
        ->assertHasNoActionErrors()
        ->assertNotified('1 modelo cadastrado');

    $template = WhatsappTemplate::query()->sole();

    expect($template->name)->toBe('retomada_atendimento')
        ->and($template->whatsapp_number_id)->toBe($chosen->id)
        ->and($template->body)->toBe('Olá, {{1}}! Podemos continuar o seu atendimento?')
        ->and($template->uses_contact_name)->toBeTrue()
        ->and($fake->reads)->toBe(2);
});

it('asks to register a number first, without calling Meta', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: resourceMetaTemplates()));

    Livewire::test(ListWhatsappTemplates::class)
        ->mountAction('fetchFromMeta')
        ->assertMountedActionModalSee(ListWhatsappTemplates::NO_NUMBER)
        ->assertMountedActionModalDontSee('retomada_atendimento');

    expect($fake->reads)->toBe(0);
});

it('says why Meta could not be read without opening the list', function () {
    loginAsAdministrator();
    WhatsappNumber::factory()->create();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: resourceMetaTemplates()));

    Livewire::test(ListWhatsappTemplates::class)
        ->mountAction('fetchFromMeta')
        ->assertActionNotMounted('fetchFromMeta')
        ->assertNotified(ListWhatsappTemplates::FETCH_FAILED_TITLE);

    expect($fake->reads)->toBe(0)
        ->and(WhatsappTemplate::query()->count())->toBe(0);
});

it('creates nothing and says why when Meta fails at the moment of registering', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning(templates: resourceMetaTemplates()));
    $number = WhatsappNumber::factory()->create();

    $component = Livewire::test(ListWhatsappTemplates::class)
        ->mountAction('fetchFromMeta')
        ->setActionData(['templates' => ['retomada_atendimento|pt_BR'], 'whatsapp_number_id' => $number->id]);

    useFakeAccountApi(FakeWhatsappAccountApi::failing(WhatsappAccountFailure::Unreachable));

    $component->callMountedAction()
        ->assertNotified(ListWhatsappTemplates::NOT_SAVED_TITLE);

    expect(WhatsappTemplate::query()->count())->toBe(0);
});
