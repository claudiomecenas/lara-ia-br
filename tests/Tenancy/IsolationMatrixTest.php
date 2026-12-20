<?php

/**
 * The eleven points in which one company must not see the other, and the tests that prove each one.
 *
 * The list is fixed on purpose: renaming or removing one of these tests breaks this file, so that a point
 * never loses its proof without somebody noticing. Each entry is a file of this folder, the name of a test
 * in it and, when the test runs over a dataset, the piece of the dataset that stands for the point.
 *
 * @return array<string, list<array{file: string, test: string, dataset?: string}>>
 */
function isolationMatrix(): array
{
    $record = 'a record written in one company exists only there';

    return [
        '1. contact' => [
            ['file' => 'DataIsolationTest.php', 'test' => $record, 'dataset' => "'contact' => ['contact', 'contacts']"],
        ],
        '2. conversation' => [
            ['file' => 'DataIsolationTest.php', 'test' => $record, 'dataset' => "'conversation' => ['conversation', 'conversations']"],
        ],
        '3. message' => [
            ['file' => 'DataIsolationTest.php', 'test' => $record, 'dataset' => "'message' => ['message', 'messages']"],
        ],
        '4. user' => [
            ['file' => 'DataIsolationTest.php', 'test' => $record, 'dataset' => "'user' => ['user', 'users']"],
            ['file' => 'SessionIsolationTest.php', 'test' => 'a person who exists only in one company enters there and is refused in the other with the usual message'],
        ],
        '5. role' => [
            ['file' => 'DataIsolationTest.php', 'test' => $record, 'dataset' => "'role' => ['role', 'roles']"],
            ['file' => 'DataIsolationTest.php', 'test' => 'the roles and permissions installed in one company do not exist in the other'],
        ],
        '6. file on the s3 disk' => [
            ['file' => 'FilesIsolationTest.php', 'test' => 'a file written in one company is not on the disk of the other nor outside of them'],
            ['file' => 'FilesIsolationTest.php', 'test' => 'the three file routes answer 404 in the other company for the id of a file'],
            ['file' => 'FilesIsolationTest.php', 'test' => 'reading or deleting by a forged path in the other company leaves the file of the first where it is'],
        ],
        '7. queued job' => [
            ['file' => 'QueueIsolationTest.php', 'test' => 'a job dispatched in a company runs in the database of that company and nowhere else'],
            ['file' => 'QueueIsolationTest.php', 'test' => 'one worker runs a job of one company and then a job of the other, each in its own company'],
        ],
        '8. scheduled command' => [
            ['file' => 'ScheduleIsolationTest.php', 'test' => 'one round of ai:close-silent closes the conversation of each company inside that company'],
            ['file' => 'ScheduleIsolationTest.php', 'test' => 'a conversation that only exists in one company is not touched by the run of the other'],
        ],
        '9. cache, the one of permissions included' => [
            ['file' => 'CacheIsolationTest.php', 'test' => 'a key written in one company is read neither in the other nor outside of a company'],
            ['file' => 'CacheIsolationTest.php', 'test' => 'a role of the same name with other permissions answers for the started company right after the cache of the other one is warm'],
        ],
        '10. realtime channel, event and authorization' => [
            ['file' => 'RealtimeIsolationTest.php', 'test' => 'each of the five events fired in a company leaves on its channel, never on the one of the other'],
            ['file' => 'RealtimeIsolationTest.php', 'test' => 'a person of a company is authorized on its channel and gets 403 on the one of the other'],
        ],
        '11. integrations API, secret and conversation id' => [
            ['file' => 'IntegrationsApiIsolationTest.php', 'test' => 'refuses the secret of a on the host of b on each of the six routes and writes nothing anywhere'],
            ['file' => 'IntegrationsApiIsolationTest.php', 'test' => 'answers 404 with the body of today for a conversation id that only exists in the other company'],
            ['file' => 'IntegrationsApiIsolationTest.php', 'test' => 'records an inbound message only in the company of the host, called with its own secret'],
        ],
    ];
}

/**
 * The body of the test of the given name in the given source: from its declaration to the next one.
 */
function isolationTestBody(string $source, string $name): ?string
{
    $start = false;

    foreach (['test', 'it'] as $function) {
        $start = strpos($source, "\n{$function}('{$name}'");

        if ($start !== false) {
            break;
        }
    }

    if ($start === false) {
        return null;
    }

    $next = preg_match('/\n(?:test|it)\(/', $source, $match, PREG_OFFSET_CAPTURE, $start + 1) === 1
        ? $match[0][1]
        : strlen($source);

    return substr($source, $start, $next - $start);
}

test('the matrix lists exactly the eleven points of isolation', function () {
    expect(array_keys(isolationMatrix()))->toHaveCount(11)
        ->and(array_map(fn (string $point): int => (int) $point, array_keys(isolationMatrix())))->toBe(range(1, 11));
});

test('each point of isolation still has its tests, in a file that goes through the two companies', function (string $point) {
    $proofs = isolationMatrix()[$point];

    expect($proofs)->not->toBeEmpty();

    foreach ($proofs as $proof) {
        $path = __DIR__.'/'.$proof['file'];

        expect(is_file($path))->toBeTrue("The file {$proof['file']} of the point [{$point}] is gone.");

        $source = (string) file_get_contents($path);
        $body = isolationTestBody($source, $proof['test']);

        expect($body)->not->toBeNull("The test [{$proof['test']}] of the point [{$point}] is gone from {$proof['file']}.")
            ->and(str_contains((string) $body, '->skip('))->toBeFalse("The test [{$proof['test']}] is skipped.")
            ->and(str_contains((string) $body, '->todo('))->toBeFalse("The test [{$proof['test']}] is a todo.")
            ->and(str_contains((string) $body, 'markTest'.'Skipped'))->toBeFalse("The test [{$proof['test']}] skips itself.")
            ->and(str_contains((string) $body, 'markTest'.'Incomplete'))->toBeFalse("The test [{$proof['test']}] is incomplete.");

        // The test, or the helpers of its file it calls, goes through both companies of the arrangement.
        expect($source)->toContain('$this->a')->toContain('$this->b');

        if (isset($proof['dataset'])) {
            expect(str_contains((string) $body, $proof['dataset']))
                ->toBeTrue("The dataset of the point [{$point}] is gone from [{$proof['test']}].");
        }
    }
})->with(array_keys(isolationMatrix()));

test('every file of the matrix runs in the folder of the two companies', function () {
    $files = array_unique(array_merge(...array_map(
        fn (array $proofs): array => array_column($proofs, 'file'),
        array_values(isolationMatrix()),
    )));

    expect($files)->toHaveCount(8);

    foreach ($files as $file) {
        expect(is_file(base_path('tests/Tenancy/'.$file)))->toBeTrue("{$file} is not in tests/Tenancy.");
    }

    expect((string) file_get_contents(base_path('tests/Pest.php')))
        ->toMatch('/->use\(TwoTenants::class\)\s*->in\(\'Tenancy\'\)/')
        ->and((string) file_get_contents(base_path('phpunit.xml')))->toContain('<directory>tests/Tenancy</directory>');
});

test('the two companies of this folder are two ready companies with different databases', function () {
    expect($this->a->isReady())->toBeTrue()
        ->and($this->b->isReady())->toBeTrue()
        ->and($this->a->getTenantKey())->not->toBe($this->b->getTenantKey())
        ->and($this->a->database()->getName())->not->toBe($this->b->database()->getName());
});
