<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Http;

/**
 * Local-only tool: reads N8N_* straight from the environment (Env::get, the same lookup as env()) on purpose,
 * so the keys never reach config/ or production.
 */
#[Signature('ai:publish-workflow')]
#[Description('Publica docs/ia/workflow.json no workflow do n8n chamado N8N_WORKFLOW_NAME (só local; não ativa)')]
class PublishAiWorkflow extends Command
{
    private const string CONFIGURATION_NODE = 'Configuração';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Este comando não roda em produção');

            return self::FAILURE;
        }

        $settings = [];
        foreach (['N8N_API_URL', 'N8N_API_KEY', 'N8N_WORKFLOW_ID', 'N8N_WORKFLOW_NAME'] as $name) {
            $value = Env::get($name);
            if (! is_string($value) || trim($value) === '') {
                $this->error("Defina {$name} no .env para publicar o workflow");

                return self::FAILURE;
            }
            $settings[$name] = trim($value);
        }

        $id = $settings['N8N_WORKFLOW_ID'];
        // The only workflow this command may touch: the name comes from the environment, never from the code.
        $workflowName = $settings['N8N_WORKFLOW_NAME'];
        $url = rtrim($settings['N8N_API_URL'], '/').'/workflows/'.rawurlencode($id);
        $request = fn (): PendingRequest => Http::withHeaders(['X-N8N-API-KEY' => $settings['N8N_API_KEY']])
            ->acceptJson()
            ->timeout(20);

        $remote = $request()->get($url);
        if (! $remote->successful()) {
            $this->error("O n8n respondeu {$remote->status()} ao ler o workflow {$id}; nada foi alterado");

            return self::FAILURE;
        }

        $remoteName = $remote->json('name');
        if ($remoteName !== $workflowName) {
            $shown = is_scalar($remoteName) ? (string) $remoteName : '';
            $this->error("O workflow {$id} chama-se '{$shown}', não '{$workflowName}'; nada foi alterado");

            return self::FAILURE;
        }

        /** @var array{name: string, nodes: list<array<string, mixed>>, connections: array<string, mixed>, settings: array<string, mixed>} $local */
        $local = json_decode((string) file_get_contents(base_path('docs/ia/workflow.json')), true, flags: JSON_THROW_ON_ERROR);

        $credentials = collect((array) $remote->json('nodes', []))
            ->filter(fn (mixed $node): bool => is_array($node) && isset($node['name']) && ! empty($node['credentials']))
            ->mapWithKeys(fn (array $node): array => [$node['name'] => $node['credentials']]);

        // Os nós "Configuração…" guardam os valores que o dono digita na tela do n8n: a publicação não os sobrescreve.
        $configurations = collect((array) $remote->json('nodes', []))
            ->filter(fn (mixed $node): bool => is_array($node) && str_starts_with((string) ($node['name'] ?? ''), self::CONFIGURATION_NODE) && is_array($node['parameters'] ?? null))
            ->mapWithKeys(fn (array $node): array => [$node['name'] => $node['parameters']]);

        // A node new in n8n carries only the credential name; n8n resolves that on its own and once linked
        // another credential of the same type. Reuse the id of the same type and name from another node.
        $knownCredentials = [];
        foreach ($credentials as $nodeCredentials) {
            foreach ((array) $nodeCredentials as $type => $credential) {
                if (is_array($credential) && isset($credential['id'], $credential['name'])) {
                    $knownCredentials[$type][$credential['name']] ??= $credential;
                }
            }
        }

        $unmatched = [];
        $nodes = array_map(function (array $node) use ($credentials, $configurations, $knownCredentials, &$unmatched): array {
            // Only a node that uses a credential here gets one: what n8n still has on the others is dropped.
            if (is_array($node['credentials'] ?? null) && $credentials->has($node['name'])) {
                $node['credentials'] = $credentials->get($node['name']);
            } elseif (is_array($node['credentials'] ?? null)) {
                foreach ($node['credentials'] as $type => $credential) {
                    $name = is_array($credential) ? (string) ($credential['name'] ?? '') : '';
                    if (isset($knownCredentials[$type][$name])) {
                        $node['credentials'][$type] = $knownCredentials[$type][$name];
                    } else {
                        $unmatched[] = "{$node['name']} ({$name})";
                    }
                }
            }

            if ($configurations->has($node['name'])) {
                $node['parameters'] = $configurations->get($node['name']);
            }

            return $node;
        }, $local['nodes']);

        $response = $request()->put($url, [
            'name' => $workflowName,
            'nodes' => $nodes,
            'connections' => $local['connections'],
            'settings' => $local['settings'],
        ]);

        if (! $response->successful()) {
            $this->error("O n8n respondeu {$response->status()} ao publicar o workflow {$id}");

            return self::FAILURE;
        }

        $this->info('Workflow '.$workflowName.' publicado ('.count($nodes).' nós); ative-o no n8n depois de ligar as credenciais e preencher o nó "Configuração"');

        if ($unmatched !== []) {
            $this->warn('Confira na tela do n8n a credencial de: '.implode(', ', $unmatched));
        }

        return self::SUCCESS;
    }
}
