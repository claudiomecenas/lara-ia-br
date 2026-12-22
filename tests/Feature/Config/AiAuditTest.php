<?php

use App\Actions\Atendimento\CloseConversationByAi;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Whatsapp\HandleMetaWebhook;
use App\Http\Controllers\Api\Integrations\ConversationController;
use App\Http\Requests\Api\Integrations\CloseByAiRequest;
use App\Http\Requests\Api\Integrations\HandoffRequest;
use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\SplFileInfo;

/**
 * What the phase of the AI of each company promised not to change, and the searches it promised to keep at zero.
 * Every searched term is put together by concatenation, so that this file never accuses itself.
 */

/**
 * The PHP files below the given folders of `app`, without their comments. Relative path => code.
 *
 * @return array<string, string>
 */
function aiAuditCode(string ...$folders): array
{
    $code = [];

    foreach ($folders as $folder) {
        $files = File::allFiles(app_path($folder));

        expect($files)->not->toBeEmpty();

        foreach ($files as $file) {
            $code["app/{$folder}/{$file->getRelativePathname()}"] = implode('', array_map(
                fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text,
                PhpToken::tokenize($file->getContents()),
            ));
        }
    }

    return $code;
}

/**
 * The files of the given ones whose code matches the pattern.
 *
 * @param  array<string, string>  $code
 * @return list<string>
 */
function aiAuditOffenders(array $code, string $pattern): array
{
    return array_keys(array_filter($code, fn (string $source): bool => preg_match($pattern, $source) === 1));
}

/**
 * The files of the phase that carry text people or the lead read: the screens, the e-mail, the refusals, the notes
 * and the prompt. Relative path => text; of a class, only its strings.
 *
 * @return array<string, string>
 */
function aiTextFiles(): array
{
    $files = [
        'app/Actions/Atendimento/Concerns/ChecksMonthlyCap.php',
        'app/Actions/Platform/SetCompanyAiCap.php',
        'app/Enums/AiFunction.php',
        'app/Enums/AiStopReason.php',
        'app/Exceptions/Atendimento/StaleAiReply.php',
        'app/Filament/Pages/AiSettings.php',
        'app/Filament/Pages/AiTutorial.php',
        'app/Filament/Platform/Resources/Companies/Tables/CompaniesTable.php',
        'app/Http/Middleware/EnsureIntegrationAccess.php',
        'app/Livewire/AiUsageBell.php',
        'app/Mail/AiUsageThresholdMail.php',
        'app/Support/Ai/MediaForAi.php',
        'app/Support/Ai/PromptBuilder.php',
        'resources/views/filament/pages/ai-settings.blade.php',
        'resources/views/filament/pages/ai-tutorial.blade.php',
        'resources/views/livewire/ai-usage-bell.blade.php',
        'resources/views/mail/ai-usage-threshold.blade.php',
    ];

    foreach (['app/Actions/Ai', 'resources/ai'] as $folder) {
        array_push($files, ...array_map(
            fn (SplFileInfo $file): string => $folder.'/'.$file->getRelativePathname(),
            File::allFiles(base_path($folder)),
        ));
    }

    $texts = [];

    foreach ($files as $file) {
        expect(is_file(base_path($file)))->toBeTrue("The file [{$file}] of the audit is gone.");

        $source = (string) file_get_contents(base_path($file));

        $texts[$file] = str_ends_with($file, '.php') && ! str_ends_with($file, '.blade.php')
            ? implode("\n", array_map(
                fn (PhpToken $token): string => $token->text,
                array_filter(
                    PhpToken::tokenize($source),
                    fn (PhpToken $token): bool => $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]),
                ),
            ))
            : $source;
    }

    return $texts;
}

/**
 * The public constants of the class and the signature of its public methods, but the constructor: what it is given
 * by the container is not part of the contract.
 *
 * @param  class-string  $class
 * @return array{constants: array<string, mixed>, methods: list<string>}
 */
function aiAuditContractOf(string $class): array
{
    $reflection = new ReflectionClass($class);
    $constants = [];
    $methods = [];

    foreach ($reflection->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
        $constants[$constant->getName()] = $constant->getValue();
    }

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isConstructor()) {
            continue;
        }

        $parameters = array_map(
            fn (ReflectionParameter $parameter): string => $parameter->getType().' $'.$parameter->getName()
                .($parameter->isDefaultValueAvailable() ? ' = '.var_export($parameter->getDefaultValue(), true) : ''),
            $method->getParameters(),
        );

        $methods[] = $method->getName().'('.implode(', ', $parameters).'): '.$method->getReturnType();
    }

    return ['constants' => $constants, 'methods' => $methods];
}

test('no screen, component, controller or command writes a setting of the company', function () {
    $code = aiAuditCode('Filament', 'Livewire', 'Http/Controllers', 'Console');

    // The class of the model is only named there, for the policy.
    expect(aiAuditOffenders($code, '/\bSetting::(?!class\b)|\bnew\s+Setting\b/'))->toBe([])
        ->and(aiAuditOffenders($code, '/\bTenantSettings::set\w*\(/'))->toBe([])
        ->and(aiAuditOffenders($code, '/\btable\(\s*[\'"]settings[\'"]/'))->toBe([]);
});

test('no screen, component, controller or command counts the usage of the AI', function () {
    $code = aiAuditCode('Filament', 'Livewire', 'Http/Controllers', 'Console');

    // They may read the meter; adding to it, warning and clearing the warnings are for the Actions.
    expect(aiAuditOffenders($code, '/\bAiUsageMeter::(?!current\(|defaultCap\(|capFor\()/'))->toBe([])
        ->and(aiAuditOffenders($code, '/\bAiUsage\b|[\'"]ai_usages[\'"]/'))->toBe([]);

    $recorders = aiAuditOffenders(aiAuditCode('Actions', 'Jobs', 'Http', 'Support', 'Services'), '/\bAiUsageMeter::record\(/');

    expect($recorders)->toBe(['app/Actions/Atendimento/RecordAiMessage.php']);
});

test('the screens of the AI write to no database', function () {
    $code = array_intersect_key(aiAuditCode('Filament', 'Livewire', 'Http/Controllers'), array_flip([
        'app/Filament/Pages/AiSettings.php',
        'app/Filament/Pages/AiTutorial.php',
        'app/Filament/Platform/Resources/Companies/Tables/CompaniesTable.php',
        'app/Http/Controllers/Api/Integrations/ConversationController.php',
        'app/Http/Controllers/Api/Integrations/MessageMediaController.php',
        'app/Livewire/AiUsageBell.php',
    ]));

    expect($code)->toHaveCount(6)
        ->and(aiAuditOffenders($code, '/\bDB::|->(?:save|saveQuietly|update|delete|forceDelete|insert|upsert)\(|::(?:create|insert|upsert|destroy)\(/'))->toBe([]);
});

test('no policy decides by the name of a role', function () {
    $code = aiAuditCode('Policies');

    expect($code)->toHaveKeys(['app/Policies/SettingPolicy.php', 'app/Policies/TenantPolicy.php'])
        ->and(aiAuditOffenders($code, '/\bUserRole\b|\bhas(?:Any|All|Exact)?Roles?\(/'))->toBe([])
        ->and(aiAuditOffenders($code, '/[\'"](?:super_admin|administrador|gerente|atendente)[\'"]/i'))->toBe([]);
});

test('no Action of conversations or contacts knows there is more than one company', function () {
    $offenders = [];

    foreach (['Actions/Atendimento', 'Actions/Contacts'] as $folder) {
        $files = File::allFiles(app_path($folder));

        expect($files)->not->toBeEmpty();

        foreach ($files as $file) {
            // The whole file, comments included.
            if (preg_match('/'.'tenan'.'(?:t|cy)/i', $file->getContents()) === 1) {
                $offenders[] = $folder.'/'.$file->getRelativePathname();
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('the resources of the API do not name the access key', function (string $resource) {
    $source = (string) file_get_contents(app_path("Http/Resources/Integrations/{$resource}.php"));

    expect($source)->not->toBe('')
        ->and(preg_match('/Ai'.'AccessKey|access'.'_key|key'.'_hash|recorded'.'_message_id|EnsureIntegration'.'Access/i', $source))->toBe(0);
})->with(['MessageResource', 'ConversationStateResource']);

test('no answer of the API gives the access key back, nor its hash', function () {
    Queue::fake();
    Stage::factory()->create(['position' => 1]);
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi()->create(['position' => 0]))->create();
    $lead = Message::factory()->for($conversation)->create();
    $key = aiAccessKeyFor($conversation);
    $hash = AiAccessKey::query()->sole()->key_hash;
    $path = "/api/integrations/conversations/{$conversation->id}";
    $headers = ['X-Ai-Access-Key' => $key];

    $answers = [
        $this->getJson($path, $headers)->assertOk(),
        $this->postJson("{$path}/ai-messages", ['body' => 'Olá!', 'message_id' => $lead->id], $headers)->assertCreated(),
        $this->postJson("{$path}/handoff", ['summary' => 'Cliente quer orçamento'], $headers)->assertOk(),
        $this->postJson("{$path}/close", ['reason' => 'price', 'summary' => 'Achou caro'], $headers)->assertConflict(),
    ];

    foreach ($answers as $answer) {
        expect($answer->headers.$answer->getContent())->not->toContain($key)->not->toContain($hash);
    }
});

test('the Actions the phase promised not to touch keep their public contract', function (string $class, array $contract) {
    expect(aiAuditContractOf($class))->toBe($contract);
})->with([
    'HandOffFromAi' => [HandOffFromAi::class, [
        'constants' => [],
        'methods' => ['handle(App\Models\Conversation $conversation, string $summary, string $aiName): void'],
    ]],
    'CloseConversationByAi' => [CloseConversationByAi::class, [
        'constants' => [],
        'methods' => ['handle(App\Models\Conversation $conversation, string $reasonKey, string $summary, string $aiName, bool $needsReview = true): void'],
    ]],
    'HandleMetaWebhook' => [HandleMetaWebhook::class, [
        'constants' => [
            'WHATSAPP_OBJECT' => 'whatsapp_business_account',
            'MESSAGES_FIELD' => 'messages',
            'FAILURE_LOG' => 'Webhook da Meta: item do lote falhou por erro inesperado',
            'FOREIGN_NUMBER_LOG' => 'Webhook da Meta: número de outra empresa recusado',
        ],
        'methods' => ['handle(string $rawBody): App\Support\MetaWebhookOutcome'],
    ]],
]);

test('the handoff and close routes keep their address, their method and what they take', function (string $name, string $request, array $rules) {
    $uri = "api/integrations/conversations/{conversation}/{$name}";
    $routes = array_values(array_filter(
        iterator_to_array(Route::getRoutes(), false),
        fn (RegisteredRoute $route): bool => $route->uri() === $uri,
    ));

    expect($routes)->toHaveCount(1)
        ->and($routes[0]->methods())->toBe(['POST'])
        ->and($routes[0]->getActionName())->toBe(ConversationController::class.'@'.$name)
        ->and($routes[0]->wheres)->toBe(['conversation' => '[0-9]+'])
        ->and((new ReflectionMethod(ConversationController::class, $name))->getParameters()[0]->getType()?->getName())->toBe($request)
        ->and(array_map(
            fn (array $fieldRules): array => array_map(strval(...), $fieldRules),
            (new $request)->rules(),
        ))->toBe($rules);
})->with([
    'handoff' => ['handoff', HandoffRequest::class, [
        'summary' => ['required', 'string', 'max:4000'],
    ]],
    'close' => ['close', CloseByAiRequest::class, [
        'reason' => ['required', 'string', 'in:"price","disrespect","other"'],
        'summary' => ['required', 'string', 'max:2000'],
    ]],
]);

test('no text of the AI calls a company anything but "empresa" nor writes the name of the product', function () {
    $offenders = [];

    foreach (aiTextFiles() as $file => $text) {
        // The placeholder of the realtime channel is a property of the component, not a text.
        $text = str_replace('{ten'.'antChannel}', '', $text);

        if (preg_match('/ten'.'ant|inqui'.'lin/iu', $text) === 1 || preg_match('/\bLa'.'ra\b(?!-)/u', $text) === 1) {
            $offenders[] = $file;
        }
    }

    expect($offenders)->toBe([]);
});
