<?php

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Actions\Atendimento\RetryMessageDelivery;
use App\Actions\Atendimento\SendAgentMedia;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\SendTemplateMessage;
use App\Actions\Atendimento\SwitchConversationNumber;
use App\Enums\Permission;
use App\Filament\Pages\AiSettings;
use App\Filament\Pages\AiSimulator;
use App\Filament\Pages\AiTutorial;
use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\MarketingAudience;
use App\Filament\Pages\WhatsappSettings;
use App\Filament\Pages\WhatsappTutorial;
use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\QuickMessages\QuickMessageResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Simulations\SimulationResource;
use App\Filament\Resources\Stages\StageResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\WhatsappNumbers\Pages\CreateWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\EditWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Filament\Resources\WhatsappTemplates\WhatsappTemplateResource;
use App\Models\Tenant;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The searches the company phase promised to keep at zero, and what it promised not to change.
 * Every searched term is put together by concatenation, so that this file never accuses itself.
 */

/**
 * The files, relative to the root of the repository, that contain the term in any of the given places.
 *
 * @param  list<string>  $places  folders or files, relative to the root of the repository
 * @return list<string>
 */
function repositoryFilesContaining(string $term, array $places, bool $caseSensitive = true): array
{
    $found = [];

    foreach ($places as $place) {
        $path = base_path($place);

        expect(file_exists($path))->toBeTrue("The place [{$place}] of the audit no longer exists.");

        $files = is_dir($path)
            ? array_map(fn (SplFileInfo $file): string => $file->getPathname(), File::allFiles($path, hidden: true))
            : [$path];

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);

            if (($caseSensitive ? strpos($content, $term) : stripos($content, $term)) !== false) {
                $found[] = ltrim(str_replace(base_path(), '', $file), '/');
            }
        }
    }

    sort($found);

    return $found;
}

/**
 * Every class of `app/Actions`, below the given folder, that has a `handle()` method.
 *
 * @return list<ReflectionMethod>
 */
function actionHandles(string $folder): array
{
    $handles = [];

    foreach (File::allFiles(app_path($folder)) as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $folder.'/'.$file->getRelativePathname());

        if ((class_exists($class) || trait_exists($class)) && method_exists($class, 'handle')) {
            $handles[] = new ReflectionMethod($class, 'handle');
        }
    }

    return $handles;
}

/**
 * The names of the types a parameter accepts.
 *
 * @return list<string>
 */
function parameterTypeNames(ReflectionParameter $parameter): array
{
    $type = $parameter->getType();

    $types = match (true) {
        $type instanceof ReflectionNamedType => [$type],
        $type instanceof ReflectionUnionType, $type instanceof ReflectionIntersectionType => $type->getTypes(),
        default => [],
    };

    return array_values(array_map(
        fn (ReflectionType $named): string => $named instanceof ReflectionNamedType ? $named->getName() : (string) $named,
        $types,
    ));
}

test('the API secret and the display timezone of the environment are read nowhere', function (string $key) {
    $places = ['app', 'config', 'routes', 'bootstrap', 'database', 'phpunit.xml', '.env.example'];

    expect(repositoryFilesContaining($key, $places))->toBe([]);
})->with([
    'the API secret' => ['N8N_'.'INTEGRATION_SECRET'],
    'the display timezone' => ['APP_'.'DISPLAY_TIMEZONE'],
]);

test('the configuration keys that carried them are gone too', function () {
    expect(config('services.n8n.'.'secret'))->toBeNull()
        ->and(config('app.'.'display_timezone'))->toBeNull()
        ->and(config('services.ai.'.'timezone'))->toBeNull();

    expect(repositoryFilesContaining('display'.'_timezone\'', ['config']))->toBe([])
        ->and(repositoryFilesContaining('services.n8n.'.'secret', ['app', 'routes', 'bootstrap']))->toBe([])
        ->and(repositoryFilesContaining('app.'.'display_timezone', ['app', 'routes', 'bootstrap', 'resources']))->toBe([])
        ->and(repositoryFilesContaining('services.ai.'.'timezone', ['app', 'routes', 'bootstrap', 'resources']))->toBe([]);
});

test('the product domain is written by hand in no code, route, view or migration', function () {
    $places = ['app', 'routes', 'resources', 'bootstrap', 'database'];

    $domain = (string) config('tenancy.product_domain');

    // The local value appears for other reasons (RF-08): the suite has its own domain, and it is the one searched.
    expect($domain)->not->toBe('')
        ->not->toBe('local'.'host')
        ->and(repositoryFilesContaining($domain, $places, caseSensitive: false))->toBe([]);

    // The example domain of the contracts of the phase is not in the code either.
    expect(repositoryFilesContaining('exemplo'.'.test', $places, caseSensitive: false))->toBe([]);
});

test('the product domain is read from the environment only in the tenancy configuration', function () {
    $key = 'PRODUCT_'.'DOMAIN';

    expect(repositoryFilesContaining($key, ['config']))->toBe(['config/tenancy.php'])
        ->and(repositoryFilesContaining($key, ['app', 'routes', 'resources', 'bootstrap', 'database']))->toBe([]);
});

test('no existing Action receives a company', function (string $folder) {
    $handles = actionHandles($folder);

    expect($handles)->not->toBeEmpty();

    foreach ($handles as $handle) {
        $where = $handle->getDeclaringClass()->getName().'::handle()';

        foreach ($handle->getParameters() as $parameter) {
            foreach (parameterTypeNames($parameter) as $type) {
                expect(is_a($type, Tenant::class, true))->toBeFalse("{$where} receives a company in \${$parameter->getName()}.")
                    ->and(preg_match('/tenan(t|cy)/i', $type))->toBe(0, "{$where} receives [{$type}].");
            }

            expect(str_contains(strtolower($parameter->getName()), 'tenant'))
                ->toBeFalse("{$where} has the parameter \${$parameter->getName()}.");
        }
    }

    // Nor do they reach for the company some other way: inside a database there is still one company only.
    $naming = array_values(array_filter(
        array_map(fn (SplFileInfo $file): string => $file->getPathname(), File::allFiles(app_path($folder))),
        fn (string $file): bool => preg_match('/tenan(t|cy)/i', (string) file_get_contents($file)) === 1,
    ));

    expect($naming)->toBe([]);
})->with([
    'Atendimento' => ['Actions/Atendimento'],
    'Contacts' => ['Actions/Contacts'],
]);

test('no handle of app/Actions takes a company as a parameter, the new ones included', function () {
    $handles = actionHandles('Actions');

    expect(count($handles))->toBeGreaterThan(50);

    foreach ($handles as $handle) {
        foreach ($handle->getParameters() as $parameter) {
            foreach (parameterTypeNames($parameter) as $type) {
                expect(is_a($type, Tenant::class, true))
                    ->toBeFalse($handle->getDeclaringClass()->getName().'::handle() receives a company.');
            }
        }
    }
});

test('the panel has the pages and the Resources it had before the phase', function () {
    $panel = Filament::getPanel('admin');

    $pages = $panel->getPages();
    $resources = $panel->getResources();

    sort($pages);
    sort($resources);

    expect($pages)->toBe([
        AiSettings::class,
        AiSimulator::class,
        AiTutorial::class,
        Atendimento::class,
        Chat::class,
        Dashboard::class,
        MarketingAudience::class,
        WhatsappSettings::class,
        WhatsappTutorial::class,
    ])->and($resources)->toBe([
        AiKnowledgeResource::class,
        ClosingReasonResource::class,
        ContactResource::class,
        ConversationResource::class,
        QuickMessageResource::class,
        RoleResource::class,
        SimulationResource::class,
        StageResource::class,
        UserResource::class,
        WhatsappNumberResource::class,
        WhatsappTemplateResource::class,
    ]);
});

test('no folder of pages or Resources was added to the panel, and the only other panel is the one of the platform', function () {
    $folders = fn (string $path): array => collect(File::directories(app_path($path)))
        ->map(fn (string $directory): string => basename($directory))
        ->sort()
        ->values()
        ->all();

    expect($folders('Filament'))->toBe(['Auth', 'Pages', 'Platform', 'Resources'])
        ->and($folders('Filament/Resources'))->toBe([
            'AiKnowledge', 'ClosingReasons', 'Contacts', 'Conversations', 'QuickMessages', 'Roles',
            'Simulations', 'Stages', 'Users', 'WhatsappNumbers', 'WhatsappTemplates',
        ])
        ->and(array_keys(Filament::getPanels()))->toBe(['admin', 'platform']);
});

test('the page of the central domain calls nobody a tenant', function () {
    $view = strtolower((string) file_get_contents(resource_path('views/central.blade.php')));

    expect($view)->not->toContain('ten'.'ant')->not->toContain('inqui'.'lino');
});

test('PHPStan runs at level 7 with nothing ignored and no baseline', function () {
    $neon = (string) file_get_contents(base_path('phpstan.neon'));

    expect($neon)->toContain('level: 7')
        ->not->toContain('ignore'.'Errors')
        ->not->toContain('base'.'line')
        ->not->toContain('excludePaths')
        ->not->toContain('reportUnmatched');

    foreach (['phpstan-'.'baseline.neon', 'phpstan-'.'baseline.php', 'phpstan.neon.dist'] as $file) {
        expect(file_exists(base_path($file)))->toBeFalse("{$file} must not exist.");
    }
});

test('outside of app/Actions/Whatsapp nobody creates or deletes a WhatsApp number, and the panel saves through the Actions', function () {
    $writes = [
        '/WhatsappNumber::(query\(\)\s*->\s*)?(create|createQuietly|forceCreate|firstOrCreate|updateOrCreate|insert|insertOrIgnore|upsert)\(/',
        '/new\s+WhatsappNumber\s*[(;]/',
        '/WhatsappNumber::destroy\(/',
        '/WhatsappNumber::[^;]*->(delete|forceDelete)\(/',
    ];
    $offenders = [];

    foreach (File::allFiles(app_path()) as $file) {
        $relative = 'app/'.$file->getRelativePathname();

        if (str_starts_with($relative, 'app/Actions/Whatsapp/')) {
            continue;
        }

        foreach ($writes as $pattern) {
            if (preg_match($pattern, $file->getContents()) === 1) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe([]);

    $folder = 'app/Filament/Resources/WhatsappNumbers';
    $deleting = array_values(array_filter(
        repositoryFilesContaining('Delete', [$folder]),
        fn (string $file): bool => preg_match('/Delete(Bulk)?Action::make\(\)/', (string) file_get_contents(base_path($file))) === 1,
    ));

    expect($deleting)->toBe([$folder.'/Pages/EditWhatsappNumber.php', $folder.'/Tables/WhatsappNumbersTable.php'])
        ->and(repositoryFilesContaining('DeleteWhatsappNumber::class)->handle(', [$folder]))->toBe($deleting)
        ->and(repositoryFilesContaining('RegisterWhatsappNumber::class)->handle(', ['app/Filament', 'app/Livewire', 'app/Http']))->toBe([$folder.'/Pages/CreateWhatsappNumber.php'])
        ->and(repositoryFilesContaining('UpdateWhatsappNumber::class)->handle(', ['app/Filament', 'app/Livewire', 'app/Http']))->toBe([$folder.'/Pages/EditWhatsappNumber.php'])
        ->and((new ReflectionMethod(CreateWhatsappNumber::class, 'handleRecordCreation'))->getDeclaringClass()->getName())->toBe(CreateWhatsappNumber::class)
        ->and((new ReflectionMethod(EditWhatsappNumber::class, 'handleRecordUpdate'))->getDeclaringClass()->getName())->toBe(EditWhatsappNumber::class);
});

test('no page, Resource or component reads the central table of numbers, but the rule of the form', function () {
    $screens = ['app/Filament', 'app/Livewire', 'app/Http', 'resources/views'];

    expect(repositoryFilesContaining('WhatsappNumber'.'Owner', $screens))->toBe([])
        ->and(repositoryFilesContaining('whatsapp_number'.'_owners', $screens))->toBe([])
        ->and(repositoryFilesContaining('WhatsappNumber'.'Registry', $screens))
        ->toBe(['app/Filament/Resources/WhatsappNumbers/Schemas/WhatsappNumberForm.php']);

    $form = (string) file_get_contents(app_path('Filament/Resources/WhatsappNumbers/Schemas/WhatsappNumberForm.php'));

    expect(preg_match_all('/WhatsappNumberRegistry::(\w+)/', $form, $calls))->toBeGreaterThan(0)
        ->and(array_values(array_unique($calls[1])))->toBe(['isTakenByAnother', 'TAKEN']);
});

test('no page, component or controller reaches the reads of the WhatsApp account at Meta', function () {
    $screens = ['app/Filament', 'app/Livewire', 'app/Http'];

    expect(repositoryFilesContaining('WhatsappAccount'.'Api', $screens))->toBe([]);
});

test('the WhatsApp sending client appears on screens only in the isConfigured() query of the conversation thread', function () {
    $screens = ['app/Filament', 'app/Livewire', 'app/Http'];
    $thread = 'app/Livewire/Chat/ConversationThread.php';

    expect(repositoryFilesContaining('WhatsappCloud'.'Api', $screens))->toBe([$thread]);

    $source = (string) file_get_contents(base_path($thread));

    // Every use of the class in the component, beyond its import, is the query of whether it is configured.
    $uses = preg_match_all('/WhatsappCloudApi\b(?!;)(.{0,40})/', $source, $matches);

    expect($uses)->toBe(1)
        ->and($matches[1][0])->toStartWith('::class)->isConfigured()');
});

test('the handle() of the seven sending and receiving Actions keeps the signature of before the phase', function (string $class, array $parameters, string $return) {
    $handle = new ReflectionMethod($class, 'handle');

    $actual = array_map(
        fn (ReflectionParameter $parameter): string => (string) $parameter->getType().' $'.$parameter->getName()
            .($parameter->isDefaultValueAvailable() ? ' = '.var_export($parameter->getDefaultValue(), true) : ''),
        $handle->getParameters(),
    );

    expect($actual)->toBe($parameters)
        ->and((string) $handle->getReturnType())->toBe($return);
})->with([
    'ReceiveWhatsappMessage' => [ReceiveWhatsappMessage::class, ['App\Support\InboundWhatsappMessage $inbound', '?string $phoneNumberId = NULL'], 'App\Support\InboundResult'],
    'RecordWhatsappStatuses' => [RecordWhatsappStatuses::class, ['array $statuses'], 'int'],
    'SendAgentMessage' => [SendAgentMessage::class, ['App\Models\Conversation $conversation', 'App\Models\User $user', 'string $body', '?int $replyToMessageId = NULL'], 'App\Models\Message'],
    'SendAgentMedia' => [SendAgentMedia::class, ['App\Models\Conversation $conversation', 'App\Models\User $user', 'array $files', '?string $caption = NULL', '?int $replyToMessageId = NULL'], 'Illuminate\Support\Collection'],
    'SendTemplateMessage' => [SendTemplateMessage::class, ['App\Models\Conversation $conversation', 'App\Models\User $user', 'App\Models\WhatsappTemplate $template'], 'App\Models\Message'],
    'RetryMessageDelivery' => [RetryMessageDelivery::class, ['App\Models\Message $message', 'App\Models\User $user'], 'App\Models\Message'],
    'SwitchConversationNumber' => [SwitchConversationNumber::class, ['App\Models\Conversation $conversation', 'App\Models\User $user', 'App\Models\WhatsappNumber $number'], 'void'],
]);

test('the eight permissions of before the phase keep their values', function () {
    $before = [
        'DeleteRecords' => 'excluir_registros',
        'ManageUsers' => 'gerenciar_usuarios',
        'ViewRoles' => 'ver_papeis',
        'ManageRoles' => 'gerenciar_papeis',
        'ManageWhatsapp' => 'gerenciar_whatsapp',
        'TeachAi' => 'ensinar_ia',
        'ExportContacts' => 'exportar_contatos',
        'MergeContacts' => 'unir_contatos',
    ];

    foreach ($before as $case => $value) {
        expect(defined(Permission::class.'::'.$case))->toBeTrue("The permission {$case} is gone.")
            ->and(constant(Permission::class.'::'.$case)->value)->toBe($value);
    }

    expect(array_slice(array_map(fn (Permission $permission): string => $permission->value, Permission::cases()), 0, 8))
        ->toBe(array_values($before));
});

test('no test calls Meta or the n8n without a fake answer in the same file', function () {
    $calls = '/Http::(?!fake\b|assert|recorded\b|preventStrayRequests\b|response\b|sequence\b)\w+\(/';
    $offenders = [];

    // This file is left out: it names the terms it searches for.
    $files = array_filter(File::allFiles(base_path('tests')), fn (SplFileInfo $file): bool => $file->getRealPath() !== __FILE__);

    foreach ($files as $file) {
        $source = $file->getContents();

        if (! str_contains($source, 'Http'.'::')) {
            continue;
        }

        $reachesOut = preg_match($calls, $source) === 1
            || preg_match('/graph\.facebook\.com|N8N[_]|services\.n8n\.\w*url/i', $source) === 1;

        if ($reachesOut && ! str_contains($source, 'Http::'.'fake(')) {
            $offenders[] = 'tests/'.$file->getRelativePathname();
        }
    }

    // A file that only asserts against the fake still has to set the fake up somewhere in the file.
    foreach ($files as $file) {
        $source = $file->getContents();

        if (preg_match('/Http::(assertSent|assertNotSent|assertSentCount|assertNothingSent|recorded)\b/', $source) === 1
            && ! str_contains($source, 'Http::'.'fake(')) {
            $offenders[] = 'tests/'.$file->getRelativePathname();
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);

    // Without the platform secret the n8n client sends nothing: a test has to set it, and the fake, on purpose.
    expect((string) file_get_contents(base_path('phpunit.xml')))->toContain('<env name="N8N_PLATFORM_SECRET" value=""/>');
});
