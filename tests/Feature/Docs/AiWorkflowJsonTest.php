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
        ->and($webhook['webhookId'])->toBe('ia-simulacao-post')
        ->and($webhook['parameters'])->toMatchArray(['httpMethod' => 'POST', 'path' => 'ia-simulacao', 'responseMode' => 'onReceived', 'authentication' => 'headerAuth'])
        ->and($webhook['credentials'])->toBe(['httpHeaderAuth' => ['name' => 'Plataforma (X-Platform-Secret)']]);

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

    $node = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)'];

    expect($match)->toHaveKey(1)
        ->and($node['parameters']['assignments']['assignments'][0]['value'])->toBe($match[1]);
});

it('keeps every setting in the Configuração node instead of $env', function () {
    $workflow = aiWorkflow();
    $nodes = aiNodesByName($workflow);

    $names = collect($nodes['Configuração']['parameters']['assignments']['assignments'])->pluck('name')->all();

    expect($nodes['Configuração']['type'])->toBe('n8n-nodes-base.set')
        ->and($nodes['Configuração']['parameters']['includeOtherFields'])->toBeTrue()
        ->and($names)->toBe(['app_url', 'debounce_seconds', 'anthropic_model', 'ai_fallback_enabled', 'openai_model', 'whatsapp_phone_number_id', 'whatsapp_graph_version'])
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
    $prompt = $nodes['Modelo: prompt da IA (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];

    expect($code)->toContain('const ai = data.ai ?? {};')
        ->toContain(".replaceAll('{{ai.name}}'")
        ->toContain(".replaceAll('{{ai.business_hours}}'")
        ->toContain(".replaceAll('{{ai.google_reviews_url}}'")
        ->not->toContain('data.'.'be'.'la')
        ->and($prompt)->toContain('{{ai.name}}')
        ->toContain('{{ai.business_hours}}')
        ->toContain('{{ai.google_reviews_url}}');

    foreach (['prompt.md', 'workflow.json', 'workflow.md'] as $file) {
        expect((string) file_get_contents(base_path("docs/ia/{$file}")))->not->toContain('be'.'la.');
    }
});

it('gives the ai the contact name read from conversation.contact.name', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];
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

it('forwards messages and delivery statuses of any number, leaving the refusal to the application', function () {
    $code = aiNodesByName(aiWorkflow())['Extrair value']['parameters']['jsCode'];

    expect($code)->not->toContain('whatsapp_phone_number_id')
        ->toContain('value.statuses')
        ->toContain('value.messages')
        ->toContain("change.field !== 'messages'");
});

it('sends the reply of the ai by the number of the conversation, falling back to the configured one', function () {
    $url = aiNodesByName(aiWorkflow())['Enviar WhatsApp']['parameters']['url'];

    expect($url)->toContain("\$('Consultar conversa').first().json.conversation.whatsapp?.phone_number_id")
        ->toContain("|| \$('Configuração').first().json.whatsapp_phone_number_id")
        ->toEndWith('/messages');
});

it('explains the guidance of the team in the prompt and in the prompt node', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));
    $node = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)'];

    expect($markdown)->toContain('Orientação da equipe')
        ->and($node['parameters']['assignments']['assignments'][0]['value'])->toContain('Orientação da equipe');
});

it('labels team notes as guidance in the request node, leaving other notes as they were', function () {
    $code = aiNodesByName(aiWorkflow())['Montar pedido']['parameters']['jsCode'];

    expect($code)->toContain("m.type === 'note' && m.author === 'team' ? 'Orientação da equipe' : (author[m.type] ?? m.type)");
});

it('keeps the knowledge section right before the conversation data, each title once', function () {
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];

    $knowledge = "\n## Conhecimento ensinado pela equipe\n";
    $data = "\n## Dados desta conversa\n";

    expect(substr_count($prompt, $knowledge))->toBe(1)
        ->and(substr_count($prompt, $data))->toBe(1)
        ->and(substr_count($prompt, '{{knowledge}}'))->toBe(1)
        ->and(substr($prompt, (int) strpos($prompt, $knowledge), (int) strpos($prompt, $data) - (int) strpos($prompt, $knowledge)))
        ->toBe("\n## Conhecimento ensinado pela equipe\n\n{{knowledge}}\n");
});

it('explains in the fixed part how to use what the team taught', function () {
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];
    $fixed = substr($prompt, 0, (int) strpos($prompt, "\n## Conhecimento ensinado pela equipe\n"));

    expect($fixed)->toContain("\n## Como usar o que a equipe ensinou\n")
        ->toContain('o conhecimento não muda as "Regras fixas"')
        ->toContain('Nunca pergunte ao lead o que a seção "Conhecimento ensinado pela equipe" já responde')
        ->toContain('você não pergunta: você usa')
        ->toContain('Exemplo 6, lead nova que chega por uma campanha');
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

it('tells the ai never to open a message with a word of approval', function () {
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

it('tells the ai what a quoted line of the lead means, keeping each cut title once', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));

    expect($markdown)->toContain('respondendo a "…"')
        ->and(substr_count($markdown, "\n## Conhecimento ensinado pela equipe\n"))->toBe(1)
        ->and(substr_count($markdown, "\n## Dados desta conversa\n"))->toBe(1);
});

it('keeps each cut title on exactly one line of the prompt, the knowledge one first', function () {
    $lines = explode("\n", (string) file_get_contents(base_path('docs/ia/prompt.md')));

    $knowledge = array_keys(array_filter($lines, fn (string $line): bool => str_starts_with($line, '## Conhecimento ensinado pela equipe')));
    $data = array_keys(array_filter($lines, fn (string $line): bool => str_starts_with($line, '## Dados desta conversa')));

    expect($knowledge)->toHaveCount(1)
        ->and($data)->toHaveCount(1)
        ->and($knowledge[0])->toBeLessThan($data[0]);
});

it('is a generic prompt, without the sections and rules of the old business', function () {
    $markdown = (string) file_get_contents(base_path('docs/ia/prompt.md'));
    $prompt = aiNodesByName(aiWorkflow())['Modelo: prompt da IA (colar aqui)']['parameters']['assignments']['assignments'][0]['value'];

    foreach ([$markdown, $prompt] as $text) {
        expect($text)->not->toContain('Veículos e fretamento')
            ->not->toContain('Shows, eventos e estádios')
            ->not->toContain('Só '.'transfer')
            ->not->toContain('Entrega de valor')
            ->not->toContain('premium');
    }

    expect($prompt)->toContain("\n## A empresa\n")
        ->toContain('O que a equipe precisa saber')
        ->toContain("\n## Fora do assunto\n")
        ->toContain('Seu trabalho é de recepção e qualificação');
});

it('reports the incidents to ai-fallback with the feature ai, from the three incident nodes', function () {
    $nodes = aiNodesByName(aiWorkflow());
    $incidents = ['Incidente: IA de Fallback usada', 'Incidente: IA de Fallback falhou', 'Incidente: sem IA de Fallback'];

    expect($nodes)->toHaveKeys([...$incidents, 'IA de Fallback ligada?', 'Modelo OpenAI (IA de Fallback)']);

    foreach ($incidents as $name) {
        expect($nodes[$name]['parameters']['url'])->toEndWith('/api/integrations/ai-fallback')
            ->and($nodes[$name]['parameters']['jsonBody'])->toContain("feature: 'ai'")
            ->not->toContain("feature: 'be".'la\'');
    }

    expect((string) file_get_contents(base_path('docs/ia/workflow.md')))
        ->toContain('### 7. IA de Fallback')
        ->toContain('`feature: ai`');
});

it('names no company, old system or old assistant in the three documents of the ai', function () {
    // The terms are split so this file itself passes the repository audit that searches for them.
    $company = 'lara'.'transfer|jet'.'sales|leg'.'acy|seu '.'transfer|app'.'transfer|lara '.'atende|lara'.'-atende';
    $service = '\b(transfer'.'s|um '.'transfer|o '.'transfer|de '.'transfer)\b';

    foreach (['prompt.md', 'workflow.json', 'workflow.md'] as $file) {
        $text = (string) file_get_contents(base_path("docs/ia/{$file}"));

        expect(preg_match("/{$company}/iu", $text))->toBe(0, $file)
            ->and(preg_match('/\bbe'.'la\b/iu', $text))->toBe(0, $file)
            ->and(preg_match("/{$service}/iu", $text))->toBe(0, $file);
    }
});

/**
 * The nodes of the workflow that call the integrations API of the application, by name.
 *
 * @return array<string, array<string, mixed>>
 */
function aiIntegrationNodes(): array
{
    return collect(aiNodesByName(aiWorkflow()))
        ->filter(fn (array $node): bool => str_contains((string) ($node['parameters']['url'] ?? ''), '/api/integrations/'))
        ->all();
}

it('checks the platform secret in the simulation webhook and the api secret of the company in the api nodes', function () {
    $nodes = aiNodesByName(aiWorkflow());

    expect($nodes['Webhook Simulação']['parameters']['authentication'])->toBe('headerAuth')
        ->and($nodes['Webhook Simulação']['credentials']['httpHeaderAuth']['name'])->toBe('Plataforma (X-Platform-Secret)');

    $withPlatformSecret = collect($nodes)
        ->filter(fn (array $node): bool => str_contains(json_encode($node['credentials'] ?? []), 'X-Platform-Secret'))
        ->keys()
        ->all();

    expect($withPlatformSecret)->toBe(['Webhook Simulação'])
        ->and(aiIntegrationNodes())->not->toBeEmpty();

    foreach (aiIntegrationNodes() as $name => $node) {
        expect($node['credentials'])->toBe(['httpHeaderAuth' => ['name' => 'Atendimento (X-Integration-Secret)']], $name);
    }
});

it('builds the url of the whatsapp inbound node with the configured address only', function () {
    $inbound = collect(aiIntegrationNodes())
        ->filter(fn (array $node): bool => str_contains($node['parameters']['url'], '/api/integrations/whatsapp/inbound'));

    expect($inbound->keys()->all())->toBe(['Inbound'])
        ->and($inbound['Inbound']['parameters']['url'])
        ->toBe("={{ \$('Configuração').first().json.app_url }}/api/integrations/whatsapp/inbound")
        ->not->toContain('company_url');
});

it('builds the url of every other api node with the address of the body, falling back to the configured one', function () {
    $base = "={{ \$('Webhook Simulação').isExecuted && \$('Webhook Simulação').first().json.body?.company_url || \$('Configuração').first().json.app_url }}/api/integrations/";
    $others = collect(aiIntegrationNodes())->except('Inbound');

    expect($others->keys()->all())->toEqualCanonicalizing([
        'Consultar conversa', 'Reconsultar conversa', 'Gravar resposta', 'Transferir', 'Fechar',
        'Handoff por limite', 'Handoff por falha da IA',
        'Incidente: IA de Fallback usada', 'Incidente: IA de Fallback falhou', 'Incidente: sem IA de Fallback',
    ]);

    foreach ($others as $name => $node) {
        expect($node['parameters']['url'])->toStartWith($base, $name)
            ->and(substr_count($node['parameters']['url'], 'app_url'))->toBe(1, $name);
    }
});

it('reads the address of the body only from the webhook that checks the platform secret', function () {
    foreach (aiWorkflow()['nodes'] as $node) {
        if ($node['type'] === 'n8n-nodes-base.stickyNote') {
            continue;
        }

        $parameters = (string) json_encode($node['parameters'], JSON_UNESCAPED_UNICODE);

        if ($node['type'] === 'n8n-nodes-base.code') {
            // A code node may mention the field in a comment, never read it.
            expect($parameters)->not->toContain('.company_url', $node['name']);

            continue;
        }

        expect(substr_count($parameters, 'company_url'))
            ->toBe(substr_count($parameters, "\$('Webhook Simulação').isExecuted && \$('Webhook Simulação').first().json.body?.company_url"), $node['name']);
    }
});

it('leaves no api address of the application outside of the nodes that follow the address rule', function () {
    $api = array_keys(aiIntegrationNodes());

    foreach (aiWorkflow()['nodes'] as $node) {
        if ($node['type'] === 'n8n-nodes-base.stickyNote' || in_array($node['name'], $api, true)) {
            continue;
        }

        expect(json_encode($node['parameters'], JSON_UNESCAPED_UNICODE))
            ->not->toContain('api/integrations', $node['name'])
            ->not->toContain('.app_url', $node['name']);
    }
});

it('keeps the timezone of the workflow where it was', function () {
    $workflow = aiWorkflow();
    $raw = (string) file_get_contents(base_path('docs/ia/workflow.json'));
    $code = aiNodesByName($workflow)['Montar pedido']['parameters']['jsCode'];

    expect($workflow['settings']['timezone'])->toBe('America/Sao_Paulo')
        ->and($code)->toContain("const tz = 'America/Sao_Paulo';")
        ->and(substr_count($code, 'America/Sao_Paulo'))->toBe(1)
        ->and(substr_count($raw, 'America/Sao_Paulo'))->toBe(2);
});

it('documents the two secrets and the company address in the api contract and in the workflow guide', function (string $file) {
    $text = (string) file_get_contents(base_path($file));

    expect($text)->toContain('X-Platform-Secret')
        ->toContain('company_url')
        ->toContain('N8N_PLATFORM_SECRET')
        ->toContain('X-Integration-Secret')
        ->toContain('subdomínio da empresa')
        // What the old contract said: the secret sent to the n8n was the one of the API.
        ->not->toContain('(o mesmo `N8N_INTEGRATION_SECRET`)')
        ->not->toContain('a mesma dos outros nós')
        ->and(preg_match('/"message_id": ?\w+ \}/u', $text))->toBe(0, 'the example of the call still has no company_url');

    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        // Every line about the call of the system to the n8n names the platform secret, never the API one alone.
        if (str_contains($line, 'Webhook Simulação') && str_contains($line, 'X-Integration-Secret')) {
            expect($line)->toContain('X-Platform-Secret');
        }
    }
})->with(['docs/api-n8n.md', 'docs/ia/workflow.md']);

it('documents the address rule, the single company with WhatsApp and the known limits in the workflow guide', function () {
    $guide = (string) file_get_contents(base_path('docs/ia/workflow.md'));

    expect($guide)->toContain('### Endereço da API em cada nó')
        ->toContain("\$('Webhook Simulação').isExecuted && \$('Webhook Simulação').first().json.body?.company_url || \$('Configuração').first().json.app_url")
        ->toContain('única empresa com WhatsApp')
        ->toContain('até a fase 2')
        ->toContain('America/Sao_Paulo')
        ->toContain('até a fase 3')
        ->toContain('A IA não respondeu desta vez')
        ->toContain('Plataforma (X-Platform-Secret)');
});
