<?php

use App\Support\Ai\AiAccessKeys;

/**
 * The three documents of the contract between the product and the workflow of the AI, after the phase in which the
 * product started to hand the prompt and the media, and to send the reply itself (RF-51, RF-54, RNF-06).
 */
const AI_CONTRACT_DOCS = ['docs/api-n8n.md', 'docs/ia/workflow.md', 'docs/ia/prompt.md'];

function aiContractDoc(string $path): string
{
    $file = base_path($path);

    expect(is_file($file))->toBeTrue("The document [{$path}] is gone.");

    return (string) file_get_contents($file);
}

/**
 * The text under a heading of the second level, up to the next one.
 */
function aiContractSection(string $path, string $heading): string
{
    preg_match('/^## '.preg_quote($heading, '/').'\n(.*?)(?=^## |\z)/ms', aiContractDoc($path), $section);

    expect($section)->toHaveKey(1);

    return $section[1];
}

it('names the access key and the media route in the three documents', function (string $path) {
    expect(aiContractDoc($path))
        ->toContain('chave de acesso')
        ->toContain(AiAccessKeys::HEADER)
        ->toContain('/conversations/{conversation}/messages/{message}/media');
})->with(AI_CONTRACT_DOCS);

it('describes the access key: where it comes, how long it lasts, what it opens and what refuses it', function () {
    expect(aiContractSection('docs/api-n8n.md', 'Autenticação, limite e erros'))
        ->toContain('`'.AiAccessKeys::BODY_FIELD.'`')
        ->toContain('`'.AiAccessKeys::HEADER.'`')
        ->toContain(AiAccessKeys::VALIDITY_MINUTES.' minutos')
        ->toContain('só da conversa')
        ->toContain('Chave de acesso inválida.');

    expect(aiContractDoc('docs/api-n8n.md'))->toContain('"'.AiAccessKeys::BODY_FIELD.'": ');
});

it('describes the media route with each refusal', function () {
    expect(aiContractSection('docs/api-n8n.md', '`GET /conversations/{conversation}/messages/{message}/media`'))
        ->toContain('| 401 |')
        ->toContain('| 404 |')
        ->toContain('| 413 |')
        ->toContain('| 415 |')
        ->toContain('5 MB')
        ->toContain('10 MB');
});

it('describes the new fields of the state of the conversation', function () {
    $document = aiContractDoc('docs/api-n8n.md');

    expect($document)->toContain('- `prompt`:')
        ->toContain('- `timezone`:')
        ->toContain('- `delivery_status`:');
});

it('describes the body of ai-messages, the single recording per key and the two refusals', function () {
    expect(aiContractSection('docs/api-n8n.md', '`POST /conversations/{conversation}/ai-messages`'))
        ->toContain('`message_id` (obrigatório')
        ->toContain('`input_tokens`')
        ->toContain('`output_tokens`')
        ->toContain('mesma chave de acesso')
        ->toContain('"reason": "stale_reply"')
        ->toContain('sem `reason`')
        ->toContain('grava e depois envia');
});

it('describes the monthly cap and says that the six variables of the ai are gone', function () {
    $variables = aiContractSection('docs/api-n8n.md', 'Variáveis do `.env`');
    $gone = ['N8N_AI_NAME', 'AI_BUSINESS_HOURS', 'AI_GOOGLE_REVIEWS_URL', 'AI_SILENCE_HOURS', 'AI_REPLY_ALERT_MINUTES', 'AI_REPLY_ALERT_EMAILS'];

    expect($variables)->toContain('| `AI_MONTHLY_CAP_DEFAULT` |')
        ->toContain('deixaram de existir');

    foreach ($gone as $name) {
        expect($variables)->toContain("`{$name}`")
            ->not->toContain("| `{$name}` |")
            ->and(substr_count(aiContractDoc('docs/api-n8n.md'), $name))->toBe(1, $name)
            ->and(aiContractDoc('docs/ia/workflow.md'))->not->toContain($name)
            ->and(aiContractDoc('docs/ia/prompt.md'))->not->toContain($name);
    }
});

it('no longer tells the old contract', function (string $path) {
    expect(aiContractDoc($path))
        // The n8n sent the reply and read the media by Meta.
        ->not->toContain('Enviar WhatsApp')
        ->not->toContain('graph.facebook.com')
        ->not->toMatch('/\b(?:n8n|workflow|fluxo) envia\b/iu')
        ->not->toMatch('/envia[^.\n]{0,40}pela Meta/iu')
        ->not->toContain('Por que enviar antes de gravar')
        // The prompt was pasted in a node.
        ->not->toContain('colar aqui')
        ->not->toMatch('/\bcol(?:e|a|ada|ado) (?:de novo|aqui|no n8n)\b/iu')
        ->not->toContain('Escola Exemplo')
        // The values of the AI came from the environment, for one company only.
        ->not->toMatch('/bloco `ai`[^.\n]*`\.env`/iu')
        ->not->toMatch('/configuração da IA vinda do `\.env`/iu')
        ->not->toContain('fase 3');
})->with(AI_CONTRACT_DOCS);

it('leaves the publication to the owner, with the two credentials that leave the n8n', function () {
    $publication = aiContractSection('docs/ia/workflow.md', 'Publicação no n8n (passos do dono)');

    expect($publication)->toContain('ai:publish-workflow')
        ->toContain('tenants:migrate')
        ->toMatch('/^\d+\. \*\*Retire do n8n as credenciais `Atendimento \(X-Integration-Secret\)` e `Meta WhatsApp \(Bearer\)`/m');

    expect(aiContractDoc('docs/ia/workflow.md'))->not->toContain('### Limitação');
});

it('describes the assembly of the prompt by its files, without a copy of it', function () {
    $document = aiContractDoc('docs/ia/prompt.md');

    expect($document)->toContain('resources/ai/fixed.md')
        ->toContain('resources/ai/cut.md')
        ->toContain('resources/ai/segments.php')
        ->toContain('resources/ai/functions/')
        ->toContain('PromptBuilder')
        ->not->toContain('````text')
        ->not->toContain('Você é {{ai.name}}');
});

it('has no real domain, e-mail nor phone', function (string $path) {
    $document = aiContractDoc($path);
    // Invented addresses, and the public ones of the two providers of the models.
    $allowed = ['example.com', 'acme.exemplo.test', 'api.anthropic.com', 'api.openai.com'];

    preg_match_all('/[\w.+-]+@([\w-]+(?:\.[\w-]+)+)/u', $document, $emails);
    preg_match_all('#https?://([^\s/`")]+)#u', $document, $hosts);
    preg_match_all('/\b(?:[a-z0-9-]+\.)+(?:com|net|org|io|app|dev|br|ai|cloud)\b/i', $document, $domains);
    preg_match_all('/\+?55\d{10,11}\b/', $document, $phones);

    expect(array_values(array_diff($emails[1], ['example.com'])))->toBe([])
        ->and(array_values(array_diff($hosts[1], [...$allowed, 'SEU-N8N', '{subdomínio}.{domínio'])))->toBe([])
        ->and(array_values(array_diff($domains[0], $allowed)))->toBe([])
        ->and(array_values(array_diff($phones[0], ['+5511900000000'])))->toBe([]);
})->with(AI_CONTRACT_DOCS);
