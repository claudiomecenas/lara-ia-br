<?php

use App\Enums\UserRole;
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
use Livewire\Livewire;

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
        ->assertDontSee('prefixo')
        ->assertDontSeeHtml('11927422521');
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
