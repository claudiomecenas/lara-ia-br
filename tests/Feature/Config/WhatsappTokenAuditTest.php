<?php

use App\Services\Whatsapp\GraphWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The searches the WhatsApp phase promised to keep at zero: the token of the environment is gone, each company
 * has its own. Every searched term is put together by concatenation, so that this file never accuses itself.
 */

/**
 * The files, relative to the root of the repository, that contain the term in any of the given places.
 *
 * @param  list<string>  $places  folders or files, relative to the root of the repository
 * @return list<string>
 */
function whatsappAuditFilesContaining(string $term, array $places): array
{
    $found = [];

    foreach ($places as $place) {
        $path = base_path($place);

        expect(file_exists($path))->toBeTrue("The place [{$place}] of the audit no longer exists.");

        $files = is_dir($path)
            ? array_map(fn (SplFileInfo $file): string => $file->getPathname(), File::allFiles($path, hidden: true))
            : [$path];

        foreach ($files as $file) {
            if (str_contains((string) file_get_contents($file), $term)) {
                $found[] = ltrim(str_replace(base_path(), '', $file), '/');
            }
        }
    }

    sort($found);

    return $found;
}

test('the WhatsApp token of the environment is read nowhere and set by no test', function (string $term) {
    $places = ['app', 'config', 'routes', 'bootstrap', 'database', 'tests', 'phpunit.xml', '.env.example'];

    expect(whatsappAuditFilesContaining($term, $places))->toBe([]);
})->with([
    'the variable' => ['WHATSAPP_'.'TOKEN'],
    'the configuration key' => ['services.whatsapp.'.'token'],
]);

test('the variable in the environment changes nothing', function () {
    $name = 'WHATSAPP_'.'TOKEN';
    $before = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];

    putenv("{$name}=tok-do-ambiente");
    $_ENV[$name] = 'tok-do-ambiente';
    $_SERVER[$name] = 'tok-do-ambiente';

    try {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.teste.1']]])]);

        $services = require base_path('config/services.php');

        expect($services['whatsapp'])->not->toHaveKey('to'.'ken')
            ->and(json_encode($services))->not->toContain('tok-do-ambiente')
            ->and(app(WhatsappCloudApi::class)->isConfigured())->toBeFalse();

        useWhatsappToken('tok-teste-123');

        app(WhatsappCloudApi::class)->sendText('100000000000001', '5511999990001', 'Oi');
    } finally {
        $before[0] === false ? putenv($name) : putenv("{$name}={$before[0]}");

        if ($before[1] === null) {
            unset($_ENV[$name]);
        } else {
            $_ENV[$name] = $before[1];
        }

        if ($before[2] === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $before[2];
        }
    }

    Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer tok-teste-123'));
    Http::assertNotSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer tok-do-ambiente'));
});

test('the Graph version and the marketing cost factor are still settings of the installation', function () {
    $services = require base_path('config/services.php');

    expect($services['whatsapp'])->toHaveKeys(['graph_version', 'marketing_cost_factor'])
        ->and(array_keys($services['whatsapp']))->toEqualCanonicalizing(['graph_version', 'marketing_cost_factor'])
        ->and((string) file_get_contents(base_path('.env.example')))->toContain('WHATSAPP_MARKETING_COST_FACTOR=');
});

test('the token is a sensitive parameter of the Graph client', function () {
    $parameter = (new ReflectionMethod(GraphWhatsappCloudApi::class, '__construct'))->getParameters()[0];

    expect($parameter->getName())->toBe('token')
        ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});

test('the old mark of the Chat, the one of the environment without a token, is gone', function () {
    expect(whatsappAuditFilesContaining('WhatsApp desligado '.'neste ambiente', ['resources', 'tests']))->toBe([])
        ->and((string) file_get_contents(resource_path('views/components/chat/delivery-status.blade.php')))
        ->toContain('Não enviada: WhatsApp não configurado nesta empresa');
});
