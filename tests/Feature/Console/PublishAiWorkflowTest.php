<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const N8N_TEST_KEY = 'chave-de-teste-nao-imprimir';

beforeEach(function () {
    // The local .env may carry real values; every test runs on invented ones and no request leaves the suite.
    $this->savedEnv = [];
    foreach (['N8N_API_URL' => 'https://n8n.exemplo.invalido/api/v1', 'N8N_API_KEY' => N8N_TEST_KEY, 'N8N_WORKFLOW_ID' => 'wf123', 'N8N_WORKFLOW_NAME' => 'Fluxo-De-Teste'] as $name => $value) {
        $this->savedEnv[$name] = $_SERVER[$name] ?? null;
        $_SERVER[$name] = $value;
    }
    Http::preventStrayRequests();
});

afterEach(function () {
    if (isset($this->savedWorkflowName)) {
        [$env, $process] = $this->savedWorkflowName;
        if ($env !== null) {
            $_ENV['N8N_WORKFLOW_NAME'] = $env;
        }
        if ($process !== false) {
            putenv('N8N_WORKFLOW_NAME='.$process);
        }
    }
    foreach ($this->savedEnv as $name => $value) {
        if ($value === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $value;
        }
    }
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function remoteWorkflow(array $overrides = []): array
{
    return [
        'id' => 'wf123',
        'name' => 'Fluxo-De-Teste',
        'active' => true,
        'nodes' => [
            ['name' => 'Consultar conversa', 'credentials' => ['httpHeaderAuth' => ['id' => '7', 'name' => 'Atendimento (X-Integration-Secret)']]],
            ['name' => 'Modelo Anthropic', 'credentials' => ['httpHeaderAuth' => ['id' => '8', 'name' => 'Anthropic (x-api-key)']]],
            ['name' => 'Nó que saiu do repositório', 'credentials' => ['httpHeaderAuth' => ['id' => '9', 'name' => 'Outra']]],
            ['name' => 'Configuração', 'parameters' => ['mode' => 'manual', 'assignments' => ['assignments' => [['id' => 'x', 'name' => 'app_url', 'value' => 'https://atende.exemplo.invalido', 'type' => 'string']]], 'includeOtherFields' => true, 'options' => []]],
        ],
        'connections' => [],
        'settings' => [],
        ...$overrides,
    ];
}

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain('Este comando não roda em produção')
        ->assertFailed();

    Http::assertNothingSent();
});

it('fails naming the missing variable', function (string $name) {
    $_SERVER[$name] = '';

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain($name)
        ->assertFailed();

    Http::assertNothingSent();
})->with(['N8N_API_URL', 'N8N_API_KEY', 'N8N_WORKFLOW_ID', 'N8N_WORKFLOW_NAME']);

it('refuses without calling n8n when the expected workflow name is missing or blank', function (?string $value) {
    if ($value === null) {
        // Absent everywhere the env lookup reads, whatever the local .env carries.
        $this->savedWorkflowName = [$_ENV['N8N_WORKFLOW_NAME'] ?? null, getenv('N8N_WORKFLOW_NAME')];
        unset($_SERVER['N8N_WORKFLOW_NAME'], $_ENV['N8N_WORKFLOW_NAME']);
        putenv('N8N_WORKFLOW_NAME');
    } else {
        $_SERVER['N8N_WORKFLOW_NAME'] = $value;
    }
    Http::fake();

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain('Defina N8N_WORKFLOW_NAME no .env para publicar o workflow')
        ->assertFailed();

    Http::assertNothingSent();
})->with([
    'absent' => [null],
    'empty' => [''],
    'only spaces' => ['   '],
]);

it('carries no workflow name in the command and in the repository workflow', function () {
    expect((string) file_get_contents(app_path('Console/Commands/PublishAiWorkflow.php')))->not->toContain('Lara'.'-Atende')
        ->and((string) file_get_contents(base_path('docs/ia/workflow.json')))->not->toContain('Lara'.'-Atende');
});

it('changes nothing when the workflow has another name', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::response(remoteWorkflow(['name' => 'Outro workflow']))]);

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain("O workflow wf123 chama-se 'Outro workflow', não 'Fluxo-De-Teste'; nada foi alterado")
        ->assertFailed();

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
});

it('puts the repository workflow keeping the credentials chosen in n8n', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::sequence()->push(remoteWorkflow())->push(['id' => 'wf123'])]);
    $local = json_decode((string) file_get_contents(base_path('docs/ia/workflow.json')), true);
    $count = count($local['nodes']);

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain("Workflow Fluxo-De-Teste publicado ({$count} nós); ative-o no n8n depois de ligar as credenciais e preencher o nó \"Configuração\"")
        ->doesntExpectOutputToContain(N8N_TEST_KEY)
        ->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://n8n.exemplo.invalido/api/v1/workflows/wf123'
        && $request->header('X-N8N-API-KEY') === [N8N_TEST_KEY]);

    Http::assertSent(function (Request $request) use ($local, $count) {
        if ($request->method() !== 'PUT') {
            return false;
        }
        $body = $request->data();
        $nodes = collect($body['nodes'])->keyBy('name');

        return $request->url() === 'https://n8n.exemplo.invalido/api/v1/workflows/wf123'
            && $request->header('X-N8N-API-KEY') === [N8N_TEST_KEY]
            && array_keys($body) === ['name', 'nodes', 'connections', 'settings']
            && $body['name'] === 'Fluxo-De-Teste'
            && count($body['nodes']) === $count
            && $body['connections'] == $local['connections']
            && $body['settings'] == $local['settings']
            && $nodes['Modelo Anthropic']['credentials'] === ['httpHeaderAuth' => ['id' => '8', 'name' => 'Anthropic (x-api-key)']]
            && $nodes['Modelo OpenAI (IA de Fallback)']['credentials'] === ['httpHeaderAuth' => ['name' => 'OpenAI (Bearer)']]
            && $nodes['Configuração']['parameters']['assignments']['assignments'][0]['value'] === 'https://atende.exemplo.invalido'
            && $nodes['Configuração']['type'] === 'n8n-nodes-base.set'
            && ! $nodes->has('Nó que saiu do repositório');
    });
});

it('drops the credential n8n still has on a node that no longer uses one', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::sequence()->push(remoteWorkflow())->push(['id' => 'wf123'])]);

    $this->artisan('ai:publish-workflow')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && ! array_key_exists('credentials', collect($request->data()['nodes'])->keyBy('name')['Consultar conversa'])
        && ! str_contains($request->body(), 'X-Integration-Secret'));
});

it('fails with the status when n8n refuses the update', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::sequence()->push(remoteWorkflow())->push(['message' => 'bad'], 400)]);

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain('400')
        ->doesntExpectOutputToContain(N8N_TEST_KEY)
        ->assertFailed();
});

it('links a node new in n8n to the credential of the same name already used by another node', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::sequence()->push(remoteWorkflow())->push(['id' => 'wf123'])]);

    $this->artisan('ai:publish-workflow')
        ->doesntExpectOutputToContain('Modelo Anthropic (repetição)')
        ->assertSuccessful();

    Http::assertSent(function (Request $request) {
        if ($request->method() !== 'PUT') {
            return false;
        }
        $nodes = collect($request->data()['nodes'])->keyBy('name');

        // n8n resolves a credential given only by name on its own and once picked another one of the same type.
        return $nodes['Modelo Anthropic (repetição)']['credentials'] === ['httpHeaderAuth' => ['id' => '8', 'name' => 'Anthropic (x-api-key)']];
    });
});

it('warns about each node whose credential could not be matched in n8n', function () {
    Http::fake(['n8n.exemplo.invalido/*' => Http::sequence()->push(remoteWorkflow())->push(['id' => 'wf123'])]);

    $this->artisan('ai:publish-workflow')
        ->expectsOutputToContain('Confira na tela do n8n a credencial de: Modelo OpenAI (IA de Fallback) (OpenAI (Bearer)), Webhook Simulação (Plataforma (X-Platform-Secret))')
        ->assertSuccessful();
});
