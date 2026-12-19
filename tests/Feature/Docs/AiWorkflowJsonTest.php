<?php

/**
 * @return array<string, mixed>
 */
function aiWorkflow(): array
{
    return json_decode((string) file_get_contents(base_path('docs/ia/workflow.json')), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, mixed>  $workflow
 * @return array<string, array<string, mixed>>
 */
function aiNodesByName(array $workflow): array
{
    return collect($workflow['nodes'])->keyBy('name')->all();
}

/**
 * @param  array<string, mixed>  $workflow
 * @return list<string>
 */
function aiTargets(array $workflow, string $from, int $output): array
{
    return collect($workflow['connections'][$from]['main'][$output] ?? [])->pluck('node')->all();
}

it('is valid json named after the n8n workflow, with unique names and ids and every connection target present', function () {
    $workflow = aiWorkflow();
    $names = collect($workflow['nodes'])->pluck('name');
    $ids = collect($workflow['nodes'])->pluck('id');

    expect($workflow['name'])->toBe('Atendimento-IA')
        ->and($names->duplicates())->toBeEmpty()
        ->and($ids->duplicates())->toBeEmpty();

    foreach ($workflow['connections'] as $from => $connection) {
        expect($names)->toContain($from);
        foreach ($connection['main'] as $targets) {
            foreach ($targets as $target) {
                expect($names)->toContain($target['node']);
            }
        }
    }
});

it('has the simulation entry feeding "Um por vez" like the Filtro does', function () {
    $workflow = aiWorkflow();
    $nodes = aiNodesByName($workflow);

    expect($nodes)->toHaveKeys(['Webhook Simulação', 'Simulação: montar item', 'É simulação?'])
        ->not->toHaveKeys(['Simulação: checar segredo', 'Simulação: recusada']);

    $webhook = $nodes['Webhook Simulação'];
    expect($webhook['type'])->toBe('n8n-nodes-base.webhook')
        ->and($webhook['typeVersion'])->toBe(2)
        ->and($webhook['webhookId'])->toBe('bela-simulacao-post')
        ->and($webhook['parameters'])->toMatchArray(['httpMethod' => 'POST', 'path' => 'bela-simulacao', 'responseMode' => 'onReceived', 'authentication' => 'headerAuth'])
        ->and($webhook['credentials'])->toBe(['httpHeaderAuth' => ['name' => 'Lara Atende (X-Integration-Secret)']]);

    expect(aiTargets($workflow, 'Webhook Simulação', 0))->toBe(['Configuração'])
        ->and(aiTargets($workflow, 'Webhook Meta (mensagens)', 0))->toBe(['Configuração'])
        ->and(aiTargets($workflow, 'Webhook Meta (verificação)', 0))->toBe(['Configuração (verificação)'])
        ->and(aiTargets($workflow, 'Configuração (verificação)', 0))->toBe(['Responder verificação'])
        ->and(aiTargets($workflow, 'Configuração', 0))->toBe(['Entrada?'])
        ->and(aiTargets($workflow, 'Entrada?', 0))->toBe(['Extrair value'])
        ->and(aiTargets($workflow, 'Entrada?', 1))->toBe(['Simulação: montar item'])
        ->and(aiTargets($workflow, 'Simulação: montar item', 0))->toBe(['Um por vez'])
        ->and($workflow['connections']['Simulação: montar item']['main'][0][0]['index'])->toBe(0)
        ->and(aiTargets($workflow, 'Filtro', 0))->toBe(['Um por vez']);
});

it('skips the WhatsApp send for simulated conversations', function () {
    $workflow = aiWorkflow();
    $switch = aiNodesByName($workflow)['É simulação?'];

    expect($switch['parameters']['output'])->toBe("={{ \$('Consultar conversa').first().json.conversation.is_simulation ? 1 : 0 }}")
        ->and(aiTargets($workflow, 'Tem resposta?', 0))->toBe(['É simulação?'])
        ->and(aiTargets($workflow, 'Tem resposta?', 1))->toBe(['Ação'])
        ->and(aiTargets($workflow, 'É simulação?', 0))->toBe(['Enviar WhatsApp'])
        ->and(aiTargets($workflow, 'É simulação?', 1))->toBe(['Gravar resposta'])
        ->and(aiTargets($workflow, 'Enviar WhatsApp', 0))->toBe(['Gravar resposta']);
});

it('keeps the prompt node byte-identical to the fenced block of docs/ia/prompt.md', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));
    preg_match('/^## O prompt\n.*?^````text\n(.*?)\n````$/ms', $markdown, $match);

    $node = aiNodesByName(aiWorkflow())['Modelo: prompt da Bela (colar aqui)'];

    expect($match)->toHaveKey(1)
        ->and($node['parameters']['assignments']['assignments'][0]['value'])->toBe($match[1]);
});

it('keeps every setting in the Configuração node instead of $env', function () {
    $workflow = aiWorkflow();
    $nodes = aiNodesByName($workflow);

    $names = collect($nodes['Configuração']['parameters']['assignments']['assignments'])->pluck('name')->all();

    expect($nodes['Configuração']['type'])->toBe('n8n-nodes-base.set')
        ->and($nodes['Configuração']['parameters']['includeOtherFields'])->toBeTrue()
        ->and($names)->toBe(['lara_atende_url', 'bela_debounce_seconds', 'anthropic_model', 'ai_fallback_enabled', 'openai_model', 'whatsapp_phone_number_id', 'whatsapp_graph_version'])
        ->and(collect($nodes['Configuração (verificação)']['parameters']['assignments']['assignments'])->pluck('name')->all())->toBe(['whatsapp_verify_token']);

    // Um "Respond to Webhook" alcançável a partir de um webhook que responde na hora derruba a execução no n8n.
    $reach = function (string $from) use ($workflow, &$reach): array {
        $seen = [];
        $stack = [$from];
        while ($stack !== []) {
            $node = array_pop($stack);
            foreach ($workflow['connections'][$node]['main'] ?? [] as $output) {
                foreach ($output as $target) {
                    if (! isset($seen[$target['node']])) {
                        $seen[$target['node']] = true;
                        $stack[] = $target['node'];
                    }
                }
            }
        }

        return array_keys($seen);
    };
    expect($reach('Webhook Simulação'))->not->toContain('Responder verificação')
        ->and($reach('Webhook Meta (mensagens)'))->not->toContain('Responder verificação')
        ->and($reach('Webhook Meta (verificação)'))->toContain('Responder verificação');

    foreach ($workflow['nodes'] as $node) {
        if ($node['type'] === 'n8n-nodes-base.stickyNote') {
            continue;
        }
        expect(json_encode($node['parameters']))->not->toContain('$env.');
    }
});

it('fills the installation values from the ai block of the api, with no placeholder of the old key', function () {
    $nodes = aiNodesByName(aiWorkflow());
    $code = $nodes['Montar pedido']['parameters']['jsCode'];
    $prompt = $nodes['Modelo: prompt da Bela (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];

    expect($code)->toContain('const ai = data.ai ?? {};')
        ->toContain(".replaceAll('{{ai.name}}'")
        ->toContain(".replaceAll('{{ai.business_hours}}'")
        ->toContain(".replaceAll('{{ai.google_reviews_url}}'")
        ->not->toContain('data.bela')
        ->and($prompt)->toContain('{{ai.name}}')
        ->toContain('{{ai.business_hours}}')
        ->toContain('{{ai.google_reviews_url}}');

    foreach (['prompt.md', 'workflow.json', 'workflow.md'] as $file) {
        expect((string) file_get_contents(base_path("docs/ia/{$file}")))->not->toContain('bela.');
    }
});

it('gives the bela the contact name read from conversation.contact.name', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da Bela (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];
    $data = substr($prompt, (int) strpos($prompt, "\n## Dados desta conversa\n"));

    expect($code)->toContain('const contactName = data.conversation.contact?.name ?? null;')
        ->toContain(".replace('{{contact_name}}', () => contactName || '(sem nome)')")
        ->and(substr_count($prompt, '{{contact_name}}'))->toBe(1)
        ->and($data)->toContain("\ncontact_name:\n{{contact_name}}\n");
});

it('no longer reads the contact snapshot in the prompt, in the workflow or in its guide', function () {
    $snapshot = 'contact_'.'context';

    foreach (['prompt.md', 'workflow.json', 'workflow.md'] as $file) {
        expect((string) file_get_contents(base_path("docs/ia/{$file}")))->not->toContain($snapshot);
    }

    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];

    // What the contact already talked about comes from `previous`, formatted for the prompt.
    expect($code)->toContain('const previous = (data.previous ?? []).map(')
        ->toContain(".replace('{{previous}}', () => previous)")
        ->not->toContain('previous_conversations')
        ->not->toContain('lookup');
});

it('forwards messages and delivery statuses of any number, leaving the refusal to Lara Atende', function () {
    $code = aiNodesByName(aiWorkflow())['Extrair value']['parameters']['jsCode'];

    expect($code)->not->toContain('whatsapp_phone_number_id')
        ->toContain('value.statuses')
        ->toContain('value.messages')
        ->toContain("change.field !== 'messages'");
});

it('sends the reply of the bela by the number of the conversation, falling back to the configured one', function () {
    $url = aiNodesByName(aiWorkflow())['Enviar WhatsApp']['parameters']['url'];

    expect($url)->toContain("\$('Consultar conversa').first().json.conversation.whatsapp?.phone_number_id")
        ->toContain("|| \$('Configuração').first().json.whatsapp_phone_number_id")
        ->toEndWith('/messages');
});

it('explains the guidance of the team in the prompt and in the prompt node', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));
    $node = aiNodesByName(aiWorkflow())['Modelo: prompt da Bela (colar aqui)'];

    expect($markdown)->toContain('Orientação da equipe')
        ->and($node['parameters']['assignments']['assignments'][0]['value'])->toContain('Orientação da equipe');
});

it('labels team notes as guidance in the request node, leaving other notes as they were', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];

    expect($code)->toContain("m.type === 'note' && m.author === 'team' ? 'Orientação da equipe' : (author[m.type] ?? m.type)");
});

it('keeps the knowledge section right before the conversation data, each title once', function () {
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da Bela (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];

    $knowledge = "\n## Conhecimento ensinado pela equipe\n";
    $data = "\n## Dados desta conversa\n";

    expect(substr_count($prompt, $knowledge))->toBe(1)
        ->and(substr_count($prompt, $data))->toBe(1)
        ->and(substr_count($prompt, '{{knowledge}}'))->toBe(1)
        ->and(substr($prompt, (int) strpos($prompt, $knowledge), (int) strpos($prompt, $data) - (int) strpos($prompt, $knowledge)))
        ->toBe("\n## Conhecimento ensinado pela equipe\n\n{{knowledge}}\n");
});

it('explains in the fixed part how to use what the team taught', function () {
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da Bela (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];
    $fixed = substr($prompt, 0, (int) strpos($prompt, "\n## Conhecimento ensinado pela equipe\n"));

    expect($fixed)->toContain("\n## Como usar o que a equipe ensinou\n")
        ->toContain('o conhecimento não muda as "Regras fixas"')
        ->toContain('a menos que o conhecimento ensinado pela equipe diga que naquele assunto há bagagem')
        ->toContain('você não pergunta: você usa')
        ->toContain('Exemplo 7');
});

it('cuts the prompt in three in the request node, caching the fixed part and the knowledge apart', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];

    expect($code)->toContain("const knowledgeMarker = '\\n## Conhecimento ensinado pela equipe\\n';")
        ->toContain('const cut = prompt.indexOf(marker, knowledgeCut);')
        ->toContain("replace('{{knowledge}}', () => taught)")
        ->toContain("|| '(nada cadastrado no momento)'")
        ->toContain('(data.knowledge ?? [])')
        ->toContain("const plain = (text) => String(text ?? '').replace(/^[ \\t]*#+[ \\t]*/gm, '');")
        ->toContain("{ type: 'text', text: knowledge, cache_control: { type: 'ephemeral' } },")
        ->toContain('`${fixed}\n${knowledge}\n${dados}`')
        ->and(substr_count($code, "cache_control: { type: 'ephemeral' }"))->toBe(2);
});

it('checks the conversation again before sending, dropping a reply the lead overtook', function () {
    $workflow = aiWorkflow();
    $nodes = aiNodesByName($workflow);

    expect(aiTargets($workflow, 'Resposta válida?', 0))->toBe(['Reconsultar conversa'])
        ->and(aiTargets($workflow, 'Reconsultar conversa', 0))->toBe(['Resposta ainda vale?'])
        ->and(aiTargets($workflow, 'Resposta ainda vale?', 0))->toBe(['Enviar ou descartar'])
        ->and(aiTargets($workflow, 'Enviar ou descartar', 0))->toBe(['Tem resposta?'])
        ->and(aiTargets($workflow, 'Enviar ou descartar', 1))->toBe(['Um por vez'])
        ->and($nodes['Reconsultar conversa']['parameters']['url'])->toBe($nodes['Consultar conversa']['parameters']['url'])
        ->and($nodes['Enviar ou descartar']['parameters']['output'])->toBe('={{ $json.stale ? 1 : 0 }}');

    $code = $nodes['Resposta ainda vale?']['parameters']['jsCode'];

    expect($code)->toContain("\$('Decidir').first().json.message_id")
        ->toContain("m.type === 'inbound' && m.id > seen")
        ->toContain('with_ai');
});

it('tells the bela never to open a message with a word of approval', function () {
    $prompt = (string) file_get_contents(base_path('docs/ia/prompt.md'));

    expect($prompt)->toContain('Perfeito saber')
        ->not->toContain('vale no máximo uma vez por conversa cada uma');
});

it('lets the greeting vary instead of a fixed welcome sentence', function () {
    $prompt = (string) file_get_contents(base_path('docs/ia/prompt.md'));
    preg_match('/^## O prompt\n.*?^````text\n(.*?)\n````$/ms', $prompt, $match);

    expect(substr_count($match[1], 'Que bom falar com você'))->toBe(0)
        ->and($match[1])->toContain('Saudação viva');
});

it('records the Meta id of the sent reply, never failing when there is none', function () {
    $body = aiNodesByName(aiWorkflow())['Gravar resposta']['parameters']['jsonBody'];

    expect($body)->toContain("wamid: (() => { try { return \$('Enviar WhatsApp').first().json.messages[0].id || ''; } catch (e) { return ''; } })()")
        ->toContain("body: \$('Validar resposta').first().json.turn.reply");
});

it('annotates quoted lines in the request node and leaves the others as they were', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];

    expect($code)->toContain('m.reply_to')
        ->toContain('respondendo a')
        ->toContain("replaceAll('\"', \"'\")")
        ->toContain("{ ai: name, team: 'Equipe', lead: 'Lead' }")
        ->toContain('if (!r) return base;');
});

it('tells the bela what a quoted line of the lead means, keeping each cut title once', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));

    expect($markdown)->toContain('respondendo a "…"')
        ->and(substr_count($markdown, "\n## Conhecimento ensinado pela equipe\n"))->toBe(1)
        ->and(substr_count($markdown, "\n## Dados desta conversa\n"))->toBe(1);
});
