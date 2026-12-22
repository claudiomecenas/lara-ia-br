<?php

/**
 * The three documents that describe the WhatsApp of a company after the phase that moved the credentials to the
 * screen of each company and the Meta webhook from the n8n to the product (RF-56, RF-57, CT-01). The name of the
 * old environment variable of the token is put together by concatenation, so this file never holds it.
 */
function whatsappDoc(string $path): string
{
    $file = base_path($path);

    expect(is_file($file))->toBeTrue("The document [{$path}] is gone.");

    return (string) file_get_contents($file);
}

function oldWhatsappTokenVariable(): string
{
    return 'WHATSAPP_'.'TOKEN';
}

it('keeps the name of the old token variable out of the three documents', function (string $path) {
    expect(whatsappDoc($path))->not->toContain(oldWhatsappTokenVariable());
})->with(['docs/envio-whatsapp.md', 'docs/api-n8n.md', 'docs/dominio.md']);

it('describes the screen, the company webhook and the connection test in docs/envio-whatsapp.md', function () {
    $document = whatsappDoc('docs/envio-whatsapp.md');

    expect($document)
        ->toContain('Configurações → WhatsApp')
        ->toContain('/webhooks/whatsapp')
        ->toContain('"Testar conexão"')
        ->toContain('"Buscar da Meta"')
        ->toContain('Não enviada: WhatsApp não configurado nesta empresa')
        ->toContain('X-Hub-Signature-256')
        ->toContain('hub.verify_token')
        ->toContain('Não há token do WhatsApp no `.env` do servidor')
        ->not->toContain('WhatsApp desligado '.'neste ambiente')
        ->not->toMatch('/^[^\n]*TOKEN=/m');
});

it('no longer says that the n8n passes the delivery statuses on in docs/envio-whatsapp.md', function () {
    $document = whatsappDoc('docs/envio-whatsapp.md');

    expect($document)
        ->not->toMatch('/repass/iu')
        ->toContain('chegam ao sistema direto pelo webhook da empresa');
});

it('starts the expected flow with the product calling the n8n in docs/api-n8n.md', function () {
    $document = whatsappDoc('docs/api-n8n.md');

    preg_match('/^## Fluxo esperado do workflow\n(.*?)^## /ms', $document, $flow);

    expect($flow)->toHaveKey(1)
        ->and($flow[1])->toStartWith("\n1. **O produto aciona o n8n.**")
        ->and($flow[1])->not->toContain('A Meta chama o webhook do n8n')
        ->and($flow[1])->toContain('Mensagem duplicada não aciona a IA de novo');
});

it('keeps POST /whatsapp/inbound described with the note that the flow no longer uses it', function () {
    $document = whatsappDoc('docs/api-n8n.md');

    preg_match('/^## `POST \/whatsapp\/inbound`\n(.*?)^## /ms', $document, $inbound);

    expect($inbound)->toHaveKey(1)
        ->and($inbound[1])->toContain('O fluxo deixou de usar esta rota')
        ->and($inbound[1])->toContain('sem mudança de formato')
        ->and($inbound[1])->toContain('Corpo: o objeto `value` do webhook da Meta.')
        ->and($inbound[1])->toContain('"statuses_applied": 0');
});

it('describes the company webhook in docs/api-n8n.md', function () {
    $document = whatsappDoc('docs/api-n8n.md');

    expect($document)
        ->toContain('## Webhook da empresa (a Meta chama o sistema)')
        ->toContain('/webhooks/whatsapp')
        ->toContain('docs/envio-whatsapp.md')
        ->toContain('`TriggerAiReply`');
});

it('lists the seven integration routes with their methods and paths in docs/api-n8n.md', function () {
    $document = whatsappDoc('docs/api-n8n.md');

    preg_match_all('/^\| `(GET|POST)` \| `([^`]+)` \|/m', $document, $rows, PREG_SET_ORDER);

    expect(array_map(fn (array $row): string => "{$row[1]} {$row[2]}", $rows))->toBe([
        'POST /whatsapp/inbound',
        'POST /ai-fallback',
        'GET /conversations/{conversation}',
        'GET /conversations/{conversation}/messages/{message}/media',
        'POST /conversations/{conversation}/ai-messages',
        'POST /conversations/{conversation}/handoff',
        'POST /conversations/{conversation}/close',
    ]);
});

it('keeps the environment table of docs/api-n8n.md without the token row', function () {
    $document = whatsappDoc('docs/api-n8n.md');

    preg_match('/^## Variáveis do `\.env`\n(.*)$/ms', $document, $variables);

    expect($variables)->toHaveKey(1)
        ->and($variables[1])->toContain('| `WHATSAPP_GRAPH_VERSION` |')
        ->and($variables[1])->not->toContain(oldWhatsappTokenVariable());
});

it('tells in docs/dominio.md that a company without a token sends nothing', function () {
    expect(whatsappDoc('docs/dominio.md'))
        ->toContain('**Sem token** (empresa sem token do WhatsApp gravado em Configurações → WhatsApp');
});

it('uses only invented e-mail addresses in the three documents', function (string $path) {
    preg_match_all('/[\w.+-]+@([\w-]+(?:\.[\w-]+)+)/u', whatsappDoc($path), $emails);

    foreach ($emails[1] as $domain) {
        expect($domain)->toBe('example.com');
    }
})->with(['docs/envio-whatsapp.md', 'docs/api-n8n.md', 'docs/dominio.md']);
