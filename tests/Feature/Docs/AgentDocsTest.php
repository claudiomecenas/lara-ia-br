<?php

use App\Enums\AiFunction;
use App\Support\Ai\SegmentCatalog;
use Illuminate\Support\Facades\Artisan;

/**
 * The three sets of documents an agent reads before touching the code: the owner's guide, the generated
 * index and the eight files of `docs/agents/`. After the company phase none of them may keep describing the
 * single-company system. The old statements are put together by concatenation, so this file never holds them.
 */

/**
 * @return array<string, list<string>> the paths of each set, relative to the root of the repository
 */
function agentDocSets(): array
{
    return [
        'CLAUDE.md' => ['CLAUDE.md'],
        'AGENTS.md' => ['AGENTS.md'],
        'docs/agents' => [
            'docs/agents/project_overview.md',
            'docs/agents/architecture.md',
            'docs/agents/tech_stack.md',
            'docs/agents/coding_guidelines.md',
            'docs/agents/domain_rules.md',
            'docs/agents/api_contracts.md',
            'docs/agents/data_model.md',
            'docs/agents/dependencies.md',
        ],
    ];
}

/**
 * `AGENTS.md` is not versioned (`.gitignore`): it is written by the tooling on the machine of whoever works
 * on the repository. Where it does not exist, as in a clean checkout, there is nothing of it to check.
 */
function skipWithoutLocalIndex(string ...$paths): void
{
    if (in_array('AGENTS.md', $paths, true) && ! is_file(base_path('AGENTS.md'))) {
        test()->markTestSkipped('AGENTS.md is not versioned and does not exist in this checkout.');
    }
}

function agentDoc(string $path): string
{
    $file = base_path($path);

    expect(is_file($file))->toBeTrue("The document [{$path}] is gone.");

    return (string) file_get_contents($file);
}

/**
 * The text of a whole set, every file one after the other.
 */
function agentDocSet(string $set): string
{
    return implode("\n", array_map(agentDoc(...), agentDocSets()[$set]));
}

/**
 * @return list<string> every document of the three sets, plus the domain overview the owner's guide points to
 */
function everyAgentDoc(): array
{
    return [...array_merge(...array_values(agentDocSets())), 'docs/dominio.md'];
}

/**
 * The section of the owner's absolute rules, from its heading to the next heading of the same level.
 */
function absoluteRules(): string
{
    $guide = agentDoc('CLAUDE.md');

    $start = strpos($guide, '## ⛔ Regras absolutas');

    expect($start)->not->toBeFalse();

    $end = strpos($guide, "\n## ", (int) $start + 1);

    return substr($guide, (int) $start, ($end === false ? strlen($guide) : $end) - (int) $start);
}

test('no document keeps a statement of the single-company system', function (string $path) {
    skipWithoutLocalIndex($path);

    $document = agentDoc($path);

    $old = [
        'one company only' => 'uma empresa '.'só',
        'the API secret of the environment' => 'N8N_'.'INTEGRATION_SECRET',
        'the display timezone of the environment' => 'APP_'.'DISPLAY_TIMEZONE',
        'the configuration key of the display timezone' => 'app.'.'display_timezone',
        'the configuration key of the AI timezone' => 'services.ai.'.'timezone',
        'the configuration key of the API secret' => 'services.n8n.'.'secret',
        'the cache in the database by default' => 'Store padrão `'.'database`',
        'the cache and the session in the database by default' => 'Cache / sessão | padrão `'.'database`',
        'the cache in memory in the suite' => 'CACHE_STORE='.'array',
        'the cache kept in PostgreSQL' => 'Dados, filas, '.'cache',
        'Redis out of use' => 'padrões da config não o '.'usam',
        'PHPStan called on the host' => 'vendor/bin/'.'phpstan',
        'Pint called on the host' => 'vendor/bin/'.'pint',
        'the whole suite on RefreshDatabase' => '`Refresh'.'Database` no banco',
        'RefreshDatabase bound to the Feature suite' => '`Refresh'.'Database` a `tests/Feature`',
        'the single nightly entry of the schedule' => 'todo dia às 03:00 no fuso de '.'exibição',
        'the API secret sent to n8n' => 'header `X-Integration-Secret`.'."\n\n".'```json'."\n".'{ "conversation_id": 12, "message_id": 31 }',
    ];

    foreach ($old as $what => $statement) {
        expect(str_contains($document, $statement))->toBeFalse("[{$path}] still states {$what}: \"{$statement}\".");
    }

    // npm and git do run on the host; Pint and PHPStan never do.
    expect(preg_match('/(Pint|PHPStan)[^.;\n]*rodam no '.'host/u', $document))->toBe(0, "[{$path}] still runs the gates on the host.");

    // The channel without a company is never named as the one the screens listen to.
    expect(preg_match('/canal privado( único)?:? `atendimento`/iu', $document))->toBe(0, "[{$path}] still names the channel without a company.")
        ->and(preg_match('/canal privado '.'único/iu', $document))->toBe(0, "[{$path}] still states the single private channel.")
        ->and(preg_match('/canal "atendimento"/u', $document))->toBe(0, "[{$path}] still draws the channel without a company.");
})->with(everyAgentDoc());

test('each set of documents describes the companies, the new commands and the test arrangement', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $expected = [
        'the command that creates a company' => 'tenants:create',
        'the command of the company settings' => 'tenants:settings',
        'the command that runs the schedule in each company' => 'tenants:each',
        'the command of the company migrations' => 'tenants:migrate',
        'the folder of the company migrations' => 'database/migrations/tenant',
        'the central database' => 'banco central',
        'the first example company' => '`exemplo`',
        'the second example company' => '`exemplo2`',
        'the test prefix' => 'teste_empresa_',
        'the company the suite runs in' => '`principal`',
        'the product domain key' => 'PRODUCT_DOMAIN',
        'the platform secret key' => 'N8N_PLATFORM_SECRET',
        'the channel of the company' => 'atendimento.{',
        'the cache in Redis' => 'Redis',
    ];

    foreach ($expected as $what => $piece) {
        expect(str_contains($text, $piece))->toBeTrue("[{$set}] does not describe {$what} ({$piece}).");
    }
})->with(array_keys(agentDocSets()));

test('the generated documents keep the notice of the /ai-context', function () {
    $generated = array_values(array_filter(
        [...agentDocSets()['AGENTS.md'], ...agentDocSets()['docs/agents']],
        fn (string $path): bool => $path !== 'AGENTS.md' || is_file(base_path($path)),
    ));

    expect(count($generated))->toBeGreaterThanOrEqual(8);

    foreach ($generated as $path) {
        expect(str_contains(agentDoc($path), '<!-- Generated by /ai-context. Manual edits are overwritten on re-run. -->'))
            ->toBeTrue("[{$path}] lost the notice.");
    }
});

test('the documents name the commands and the gates the repository really has', function () {
    $commands = array_keys(Artisan::all());

    expect($commands)->toContain('tenants:create', 'tenants:settings', 'tenants:each', 'tenants:migrate');

    foreach (['CLAUDE.md', 'AGENTS.md'] as $path) {
        if ($path === 'AGENTS.md' && ! is_file(base_path($path))) {
            continue;
        }

        $document = agentDoc($path);

        expect(str_contains($document, 'vendor/bin/sail test --compact'))->toBeTrue()
            ->and(str_contains($document, 'vendor/bin/sail bin phpstan analyse --no-progress'))->toBeTrue()
            ->and(str_contains($document, 'vendor/bin/sail bin pint --dirty --format agent'))->toBeTrue();
    }

    // In the owner's guide the three gates are in the section of the gates itself, not only in the appended guidelines.
    $guide = agentDoc('CLAUDE.md');
    $start = (int) strpos($guide, '## Portões antes de todo commit');
    $gates = substr($guide, $start, (int) strpos($guide, "\n## ", $start + 1) - $start);

    expect($start)->toBeGreaterThan(0)
        ->and($gates)->toContain('vendor/bin/sail test --compact')
        ->toContain('vendor/bin/sail bin phpstan analyse --no-progress')
        ->toContain('vendor/bin/sail bin pint --dirty --format agent');
});

test('the documents call the example companies by the names the seeder gives them', function () {
    $seeder = (string) file_get_contents(database_path('seeders/DemoSeeder.php'));

    expect($seeder)->toContain("'exemplo'")->toContain("'exemplo2'");

    foreach (array_keys(agentDocSets()) as $set) {
        if ($set === 'AGENTS.md' && ! is_file(base_path('AGENTS.md'))) {
            continue;
        }

        expect(str_contains(agentDocSet($set), 'admin@example.com'))->toBeTrue("[{$set}] does not say who enters the example companies.");
    }
});

test('the absolute rules of the owner keep their four rules', function () {
    $rules = absoluteRules();

    expect($rules)
        ->toContain('### 1. Banco de dados')
        ->toContain('### 2. Servidores de produção')
        ->toContain('### 3. Git')
        ->toContain('### 4. n8n')
        ->toContain('**NUNCA rodar comando que apague, recrie ou altere dados em massa**')
        ->toContain('Recriar o banco local (`migrate:fresh --seed`) é **para o dono rodar**.')
        ->toContain('**NUNCA acessar servidor de produção.**')
        ->toContain('JAMAIS commitar na `main`')
        ->toContain('**NUNCA `git merge` e NUNCA `git push`')
        ->toContain('**NUNCA comandos destrutivos de git:**')
        ->toContain('**Só um workflow pode ser lido ou alterado: o que tem o nome guardado em `N8N_WORKFLOW_NAME`.**');

    expect(substr_count($rules, "\n### "))->toBe(4);
});

test('the sentence about the test database now covers the company databases the tests create', function () {
    $sentences = array_values(array_filter(
        preg_split('/\R/', absoluteRules()) ?: [],
        fn (string $line): bool => str_contains($line, '**Permitido:**'),
    ));

    expect($sentences)->toHaveCount(1)
        ->and($sentences[0])->toContain('`testing`')
        ->toContain('teste_empresa_')
        ->toContain('leitura (`SELECT`, tinker só leitura)')
        ->toContain('`migrate` para frente quando a tarefa pede uma migration nova');
});

test('no set of documents keeps a statement of the WhatsApp of the environment', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $token = 'WHATSAPP_'.'TOKEN';

    $old = [
        'the token of the environment' => $token,
        'Meta talking to the n8n' => 'Meta ──webhook──> '.'n8n',
        'the n8n passing the webhook on' => 'o n8n '.'repassa',
        'the entrance only through the n8n' => 'a entrada é o '.'repasse do n8n',
        'no route for the verification of Meta' => 'não há rota de '.'verificação da Meta',
        'the central database with five tables' => '`tenants`, `domains`, `jobs`, '.'`job_batches`',
        'eight permissions installed' => 'instala 8 '.'permissões',
    ];

    foreach ($old as $what => $statement) {
        expect(str_contains($text, $statement))->toBeFalse("[{$set}] still states {$what}: \"{$statement}\".");
    }
})->with(array_keys(agentDocSets()));

test('each set of documents describes the WhatsApp of the company', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $expected = [
        'the settings screen' => 'Configurações → WhatsApp',
        'the tutorial' => 'Tutorial da Meta',
        'the permission of the screen' => 'configurar_whatsapp',
        'the webhook of the company' => '/webhooks/whatsapp',
        'the signature check' => 'VerifyMetaSignature',
        'the job that asks the AI' => 'TriggerAiReply',
        'the central table of numbers' => 'whatsapp_number_owners',
        'the folder of the WhatsApp Actions' => 'app/Actions/Whatsapp',
        'the health route on any host' => '`/up`',
    ];

    foreach ($expected as $what => $piece) {
        expect(str_contains($text, $piece))->toBeTrue("[{$set}] does not describe {$what} ({$piece}).");
    }
})->with(array_keys(agentDocSets()));

test('the owner guide takes the WhatsApp of the company out of the scope still to come', function () {
    $guide = agentDoc('CLAUDE.md');

    $start = strpos($guide, '## Fora de escopo até nova fase');

    expect($start)->not->toBeFalse();

    $end = strpos($guide, "\n## ", (int) $start + 1);
    $outOfScope = substr($guide, (int) $start, ($end === false ? strlen($guide) : $end) - (int) $start);

    expect($outOfScope)->not->toContain('WhatsApp e IA por '.'empresa')
        ->and(substr_count(substr($guide, 0, (int) $start), 'WhatsApp da empresa'))->toBeGreaterThanOrEqual(1);
});

test('no set of documents still says that the platform has no panel nor people', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = mb_strtolower(agentDocSet($set));

    $old = [
        'no person of the platform' => 'não existe usuário '.'de plataforma',
        'no panel of the platform' => 'não existe '.'painel',
        'a central domain without a panel' => 'página simples e '.'não tem painel',
        'a central domain that only has its page' => 'o domínio central responde só '.'a view',
        'a central database without sessions' => 'não existe tabela `users` nem '.'`sessions`',
        'a company guard on the whole web group' => 'guarda os grupos '.'`web` e `api`',
        'a company guard at the start of the web group' => 'início de '.'`web` e `api`',
        'a company born only on the terminal' => 'cadastro da empresa '.'pela web',
    ];

    foreach ($old as $what => $statement) {
        expect(str_contains($text, $statement))->toBeFalse("[{$set}] still states {$what}: \"{$statement}\".");
    }
})->with(array_keys(agentDocSets()));

test('each set of documents describes the panel of the platform', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $expected = [
        'the address of the panel' => '/plataforma',
        'the central table of people' => 'platform_users',
        'the command that creates a person' => 'platform:user {name} {email}',
        'the command that lets a person back in' => 'platform:user-reset',
        'the guard of the panel' => 'guarda `platform`',
        'the middleware of the central domain' => 'EnsureCentral',
        'the second factor' => 'autenticador',
        'the screen that creates a company' => 'Nova empresa',
        'the lock of the creation' => 'Cache::lock',
        'the Actions of the platform' => 'app/Actions/Platform',
        'the step by step of the owner' => 'docs/plataforma.md',
    ];

    foreach ($expected as $what => $piece) {
        expect(str_contains($text, $piece))->toBeTrue("[{$set}] does not describe {$what} ({$piece}).");
    }
})->with(array_keys(agentDocSets()));

test('the lists of central tables name the people and the sessions of the platform', function (string $path, string $start) {
    skipWithoutLocalIndex($path);

    $lines = array_values(array_filter(
        explode("\n", agentDoc($path)),
        fn (string $line): bool => str_contains($line, $start),
    ));

    expect($lines)->toHaveCount(1);

    // Only the sentence about the central database: the company database has a table of sessions too.
    $central = (string) preg_replace('/(Cada empresa tem um banco|Banco da empresa:|1 banco por empresa).*$/u', '', $lines[0]);

    expect($central)->toContain('`platform_users`')
        ->toContain('`sessions`')
        ->toContain('`whatsapp_number_owners`');
})->with([
    'CLAUDE.md' => ['CLAUDE.md', '- **Dois bancos.**'],
    'AGENTS.md' => ['AGENTS.md', '- Banco central: só'],
    'architecture.md' => ['docs/agents/architecture.md', '- 2 bancos: o banco central'],
    'dependencies.md' => ['docs/agents/dependencies.md', '| PostgreSQL 18 | banco central'],
]);

test('the owner guide keeps the commands of the platform for the owner and only the rest of the panel out of scope', function () {
    $guide = agentDoc('CLAUDE.md');

    preg_match('/^- \*\*Comandos\.\*\*.*$/mu', $guide, $commands);
    preg_match('/^## Fora de escopo até nova fase\n(.*?)(?=^## |^===|\z)/msu', $guide, $outOfScope);

    expect($commands[0] ?? '')->toContain('`platform:user {name} {email}`')
        ->toContain('`platform:user-reset {email} --new-password --reset-2fa`')
        ->toContain('**Nenhum deles é rodado pelo Claude Code no ambiente local nem em produção:**')
        ->and($outOfScope[1] ?? '')->toContain('o restante do painel do dono da plataforma')
        ->not->toContain('cadastro embutido da Meta, painel do dono da plataforma');
});

test('no document keeps a statement of the single AI of the installation', function (string $path) {
    skipWithoutLocalIndex($path);

    $document = agentDoc($path);

    $old = [
        'the configuration key of the name' => 'services.n8n.'.'ai_name',
        'the name in the environment' => 'N8N_'.'AI_NAME',
        'the configuration keys of the behavior' => 'services.'.'ai.',
        'the keys of the environment as a group' => '`AI'.'_*`',
        'the business hours in the environment' => 'AI_'.'BUSINESS_HOURS',
        'the reviews link in the environment' => 'AI_'.'GOOGLE_REVIEWS_URL',
        'the hours of silence in the environment' => 'AI_'.'SILENCE_HOURS',
        'the warning in the environment' => 'AI_'.'REPLY_ALERT_',
        'the AI of one company only' => 'só pela empresa '.'cujas credenciais',
        'the way around for the other companies' => 'desligue "atendida '.'pela IA"',
        'the test of the name in the environment' => 'AiName'.'Test',
        'the reply sent by the n8n' => 'enviada pelo '.'workflow do n8n',
        'the credential of Meta in the n8n' => 'Meta WhatsApp '.'(Bearer)',
        'nine permissions installed' => 'instala 9 '.'permissões',
    ];

    foreach ($old as $what => $statement) {
        expect(str_contains($document, $statement))->toBeFalse("[{$path}] still states {$what}: \"{$statement}\".");
    }
})->with([...everyAgentDoc(), 'docs/envio-whatsapp.md', 'docs/plataforma.md']);

test('each set of documents describes the AI of the company', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $expected = [
        'the settings screen' => 'Configurações → IA',
        'the permission of the screen' => 'configurar_ia',
        'the folder of the Actions' => 'app/Actions/Ai',
        'the builder of the prompt' => 'PromptBuilder',
        'the header of the access key' => 'X-Ai-Access-Key',
        'the company table of the keys' => 'ai_access_keys',
        'the media route' => 'conversations/{conversation}/messages/{message}/media',
        'the refusal of a stale reply' => 'stale_reply',
        'the central table of the usage' => 'ai_usages',
        'the cap of the company' => 'ai_monthly_cap',
        'the default cap' => 'AI_MONTHLY_CAP_DEFAULT',
        'the handoff of every conversation' => 'HandOffOpenAiConversations',
    ];

    foreach ($expected as $what => $piece) {
        expect(str_contains($text, $piece))->toBeTrue("[{$set}] does not describe {$what} ({$piece}).");
    }
})->with(array_keys(agentDocSets()));

test('the lists of central tables name the usage of the AI', function (string $path, string $start) {
    skipWithoutLocalIndex($path);

    $lines = array_values(array_filter(
        explode("\n", agentDoc($path)),
        fn (string $line): bool => str_contains($line, $start),
    ));

    expect($lines)->toHaveCount(1);

    $central = (string) preg_replace('/(Cada empresa tem um banco|Banco da empresa:|1 banco por empresa).*$/u', '', $lines[0]);

    expect($central)->toContain('`ai_usages`')->not->toContain('`ai_access_keys`');
})->with([
    'CLAUDE.md' => ['CLAUDE.md', '- **Dois bancos.**'],
    'AGENTS.md' => ['AGENTS.md', '- Banco central: só'],
    'architecture.md' => ['docs/agents/architecture.md', '- 2 bancos: o banco central'],
    'dependencies.md' => ['docs/agents/dependencies.md', '| PostgreSQL 18 | banco central'],
]);

test('the owner guide reads the name of the AI from the company and takes the AI of each company out of the scope still to come', function () {
    $guide = agentDoc('CLAUDE.md');

    preg_match('/^Sistema de atendimento ao cliente.*$/mu', $guide, $introduction);
    preg_match('/^- \*\*IA da empresa\.\*\*.*$/mu', $guide, $ai);
    preg_match('/^- \*\*Limites até as próximas fases:\*\*.*$/mu', $guide, $limits);
    preg_match('/^## Fora de escopo até nova fase\n(.*?)(?=^## |^===|\z)/msu', $guide, $outOfScope);

    expect($introduction[0] ?? '')->toContain('Configurações → IA')->toContain('`AiSettings::name()`')
        ->and($ai[0] ?? '')->toContain('grava e depois envia')
        ->and($limits[0] ?? '')->toContain('`N8N_SIMULATION_WEBHOOK_URL`')
        ->and($outOfScope[1] ?? '')->toContain('chave de IA da própria empresa')
        ->not->toContain('IA por '.'empresa')
        ->not->toContain('escolher o nome da '.'IA');
});

test('each set of documents describes the catalog of segments, the tutorial and the functions still to come', function (string $set) {
    skipWithoutLocalIndex(...agentDocSets()[$set]);

    $text = agentDocSet($set);

    $expected = [
        'the catalog' => 'SegmentCatalog',
        'the size of the catalog' => '41 segmentos',
        'the file of the catalog' => 'resources/ai/segments.php',
        'the status of a segment not proved yet' => 'rascunho',
        'the only segment proved' => 'Delivery de comida',
        'the fixed restrictions' => 'resources/ai/restrictions/',
        'the suggested knowledge' => 'CreateSuggestedKnowledge',
        'the tutorial' => 'Tutorial da IA',
        'the page of the tutorial' => 'AiTutorial',
        'the functions still to come' => '"em breve"',
    ];

    foreach ($expected as $what => $piece) {
        expect(str_contains($text, $piece))->toBeTrue("[{$set}] does not describe {$what} ({$piece}).");
    }
})->with(array_keys(agentDocSets()));

test('no document still says that the catalog has only the generic segment', function (string $path) {
    skipWithoutLocalIndex($path);

    $document = agentDoc($path);

    $old = [
        'a catalog of one segment' => 'só tem "Outro '.'segmento"',
        'a catalog of one segment today' => 'hoje só "Outro '.'segmento"',
        'a catalog of one segment in the guide of the prompt' => 'o catálogo tem um '.'segmento',
        'the catalog still to come' => 'além de "Outro '.'segmento"',
        'the style still to come' => 'campos de estilo '.'na tela',
    ];

    foreach ($old as $what => $statement) {
        expect(str_contains($document, $statement))->toBeFalse("[{$path}] still states {$what}: \"{$statement}\".");
    }
})->with([...everyAgentDoc(), 'docs/ia/prompt.md']);

test('the guide of the prompt describes the catalog, the restrictions with their legal review, the style, the functions and the tutorial', function () {
    $guide = agentDoc('docs/ia/prompt.md');

    foreach (SegmentCatalog::all() as $segment) {
        expect(str_contains($guide, $segment->name))->toBeTrue("[docs/ia/prompt.md] does not list the segment \"{$segment->name}\".");
    }

    foreach (AiFunction::cases() as $function) {
        expect(str_contains($guide, $function->label()))->toBeTrue("[docs/ia/prompt.md] does not name the function \"{$function->label()}\".");
    }

    expect($guide)->toContain('41 segmentos')
        ->toContain('`rascunho`')
        ->toContain('`testado`')
        ->toContain('resources/ai/restrictions/')
        ->toContain('revisão jurídica')
        ->toContain('## O estilo')
        ->toContain('"em breve"')
        ->toContain('Configurações → Tutorial da IA');
});
