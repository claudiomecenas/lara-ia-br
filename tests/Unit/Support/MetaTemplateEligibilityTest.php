<?php

use App\Enums\WhatsappTemplateCategory;
use App\Services\Whatsapp\MetaTemplate;
use App\Support\MetaTemplateEligibility;

/**
 * An approved template of Meta with an invented name, made of the given components (a plain body by default).
 *
 * @param  list<array<string, mixed>>|null  $components
 */
function metaTemplate(?array $components = null, string $category = 'UTILITY', string $name = 'retomada_atendimento', string $language = 'pt_BR'): MetaTemplate
{
    return new MetaTemplate($name, $language, $category, 'APPROVED', $components ?? [
        ['type' => 'BODY', 'text' => 'Olá! Podemos continuar o seu atendimento?'],
    ]);
}

it('refuses with its reason a template the register cannot take', function (MetaTemplate $template, string $reason) {
    expect(MetaTemplateEligibility::reason($template))->toBe($reason);
})->with([
    'cabeçalho de imagem' => [fn () => metaTemplate([
        ['type' => 'HEADER', 'format' => 'IMAGE'],
        ['type' => 'BODY', 'text' => 'Olá! Veja a nossa novidade.'],
    ]), MetaTemplateEligibility::MEDIA_HEADER],
    'variável no cabeçalho' => [fn () => metaTemplate([
        ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Pedido {{1}}'],
        ['type' => 'BODY', 'text' => 'Olá! Seu pedido saiu.'],
    ]), MetaTemplateEligibility::HEADER_VARIABLE],
    'botão de endereço com variável' => [fn () => metaTemplate([
        ['type' => 'BODY', 'text' => 'Olá! Acompanhe o pedido.'],
        ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Ver', 'url' => 'https://exemplo.test/pedido/{{1}}']]],
    ]), MetaTemplateEligibility::URL_BUTTON_VARIABLE],
    'botão de código' => [fn () => metaTemplate([
        ['type' => 'BODY', 'text' => 'Seu código chegou.'],
        ['type' => 'BUTTONS', 'buttons' => [['type' => 'COPY_CODE', 'text' => 'Copiar']]],
    ]), MetaTemplateEligibility::CODE_BUTTON],
    'botão de senha única' => [fn () => metaTemplate([
        ['type' => 'BODY', 'text' => 'Seu código chegou.'],
        ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'text' => 'Copiar']]],
    ]), MetaTemplateEligibility::CODE_BUTTON],
    '{{3}} no corpo' => [fn () => metaTemplate([
        ['type' => 'BODY', 'text' => 'Olá, {{1}}! Aqui é {{2}}, sobre {{3}}.'],
    ]), MetaTemplateEligibility::UNKNOWN_VARIABLE],
    '{{2}} sem {{1}}' => [fn () => metaTemplate([
        ['type' => 'BODY', 'text' => 'Aqui é {{2}}. Podemos continuar?'],
    ]), MetaTemplateEligibility::ATTENDANT_WITHOUT_CONTACT],
    'categoria de autenticação' => [fn () => metaTemplate(category: 'AUTHENTICATION'), MetaTemplateEligibility::UNKNOWN_CATEGORY],
    'nome com maiúscula' => [fn () => metaTemplate(name: 'Retomada'), MetaTemplateEligibility::INVALID_NAME],
    'nome acima de 100' => [fn () => metaTemplate(name: str_repeat('a', 101)), MetaTemplateEligibility::INVALID_NAME],
    'idioma acima de 10' => [fn () => metaTemplate(language: 'pt_BR_extra'), MetaTemplateEligibility::INVALID_LANGUAGE],
    'sem corpo' => [fn () => metaTemplate([['type' => 'FOOTER', 'text' => 'Equipe']]), MetaTemplateEligibility::INVALID_BODY],
    'corpo acima de 1.024' => [fn () => metaTemplate([['type' => 'BODY', 'text' => str_repeat('a', 1025)]]), MetaTemplateEligibility::INVALID_BODY],
]);

it('takes a fixed text header, a footer and a fixed quick reply button, with the body of Meta', function () {
    $template = metaTemplate([
        ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Atendimento'],
        ['type' => 'BODY', 'text' => 'Olá! Podemos continuar o seu atendimento?'],
        ['type' => 'FOOTER', 'text' => 'Equipe de atendimento'],
        ['type' => 'BUTTONS', 'buttons' => [
            ['type' => 'QUICK_REPLY', 'text' => 'Sim, pode continuar'],
            ['type' => 'URL', 'text' => 'Site', 'url' => 'https://exemplo.test/ajuda'],
            ['type' => 'PHONE_NUMBER', 'text' => 'Ligar', 'phone_number' => '+5511999990000'],
        ]],
    ], category: 'MARKETING');

    expect(MetaTemplateEligibility::reason($template))->toBeNull()
        ->and(MetaTemplateEligibility::data($template))->toBe([
            'name' => 'retomada_atendimento',
            'language' => 'pt_BR',
            'category' => WhatsappTemplateCategory::Marketing,
            'body' => 'Olá! Podemos continuar o seu atendimento?',
            'uses_contact_name' => false,
            'uses_attendant_name' => false,
        ]);
});

it('turns on the marks by the variables of the body', function (string $body, bool $contact, bool $attendant) {
    $template = metaTemplate([['type' => 'BODY', 'text' => $body]]);

    expect(MetaTemplateEligibility::reason($template))->toBeNull()
        ->and(MetaTemplateEligibility::data($template)['uses_contact_name'])->toBe($contact)
        ->and(MetaTemplateEligibility::data($template)['uses_attendant_name'])->toBe($attendant);
})->with([
    '{{1}}' => ['Olá, {{1}}! Podemos continuar?', true, false],
    '{{1}} e {{2}}' => ['Olá, {{1}}! Aqui é {{2}}. Podemos continuar?', true, true],
]);
