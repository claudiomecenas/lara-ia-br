<?php

/**
 * The nine points in which the AI of one company must not touch the other, and the tests that prove each one
 * (RF-55 of the phase of the AI of each company). It follows the design of `IsolationMatrixTest.php`, which stays
 * as it is, together with the ones of the WhatsApp and of the platform.
 *
 * The list is fixed on purpose: renaming, removing or skipping one of these tests breaks this file, so that a
 * point never loses its proof without somebody noticing. Each entry is a file of this folder and the name of a
 * test in it.
 *
 * @return array<string, list<array{file: string, test: string}>>
 */
function aiIsolationMatrix(): array
{
    return [
        '1. prompt, timezone and ai block of each company' => [
            ['file' => 'AiPromptIsolationTest.php', 'test' => 'each company hands over its own prompt, timezone and ai block'],
        ],
        // That a key opens neither another conversation of a nor anything once expired takes one company only:
        // `tests/Feature/Api/Integrations/AccessKeyAuthTest.php` proves it.
        '2. access key of a worth nothing in b' => [
            ['file' => 'AccessKeyIsolationTest.php', 'test' => 'refuses the key of a on the host of b, even with a conversation of the same id there, and writes nothing'],
        ],
        '3. usage of a not added to b' => [
            ['file' => 'AiUsageIsolationTest.php', 'test' => 'adds the replies of a to the usage of a, tokens included, and nothing to b'],
        ],
        '4. cap of a stops only the AI of a' => [
            ['file' => 'AiUsageIsolationTest.php', 'test' => 'keeps the cap of a away from b'],
            ['file' => 'AiCapIsolationTest.php', 'test' => 'the reply that reaches the cap of a hands off a, warns the administrators of a and leaves b alone'],
            ['file' => 'AiCapIsolationTest.php', 'test' => 'at the cap of a, a new conversation of a goes to the team without calling the n8n, and b goes on with the AI'],
        ],
        '5. media of a out of the reach of the key of b' => [
            ['file' => 'MediaIsolationTest.php', 'test' => 'the key of one company does not open the media of the other'],
            ['file' => 'MediaIsolationTest.php', 'test' => 'each company hands over the file of its own disk'],
        ],
        '6. AI turned off in a goes on in b' => [
            ['file' => 'AiStoppedIsolationTest.php', 'test' => 'the same message goes to the team in a, with the AI off, and to the AI in b'],
            ['file' => 'AiStoppedIsolationTest.php', 'test' => 'turning the AI off in a hands off the conversations of a and leaves b alone'],
        ],
        '7. configuration of each company, read by the scheduled commands' => [
            ['file' => 'AiSettingsIsolationTest.php', 'test' => 'the configuration of the AI stored in one company leaves the other with the defaults'],
            ['file' => 'AiSettingsIsolationTest.php', 'test' => 'ai:close-silent closes by the hours of silence of each company'],
            ['file' => 'AiSettingsIsolationTest.php', 'test' => 'ai:watch-replies marks by the minutes of each company'],
            ['file' => 'AiSettingsIsolationTest.php', 'test' => 'the e-mail of ai:watch-replies goes only to the addresses of the company of the lead'],
        ],
        '8. reply of the AI of a sent with the token of a' => [
            ['file' => 'AiReplyDeliveryIsolationTest.php', 'test' => 'sends the reply of each company with its own token, through one worker'],
        ],
        '9. stale reply judged by the messages of its own company' => [
            ['file' => 'StaleAiReplyIsolationTest.php', 'test' => 'judges a stale reply only by the messages of the lead in the same company'],
        ],
    ];
}

/**
 * The body of the test of the given name in the given source, from its declaration to the next one.
 */
function aiIsolationTestBody(string $source, string $name): ?string
{
    $quoted = preg_quote($name, '/');

    if (preg_match("/\n[ \t]*(?:test|it)\('{$quoted}'/", $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }

    $start = $match[0][1];

    $next = preg_match('/\n[ \t]*(?:test|it|describe)\(/', $source, $following, PREG_OFFSET_CAPTURE, $start + 1) === 1
        ? $following[0][1]
        : strlen($source);

    return substr($source, $start, $next - $start);
}

/**
 * Whether the test reaches the company: by its property, or by a variable that takes its name.
 */
function aiIsolationTestReaches(string $body, string $company): bool
{
    return preg_match('/\$this->'.$company.'\b/', $body) === 1
        || (str_contains($body, '$this->{$') && str_contains($body, "'{$company}'"));
}

test('the matrix of the AI lists exactly the nine points of RF-55', function () {
    expect(array_map(fn (string $point): int => (int) $point, array_keys(aiIsolationMatrix())))->toBe(range(1, 9));
});

test('each point of the AI still has its tests, not skipped, and each goes through the two companies', function (string $point) {
    $proofs = aiIsolationMatrix()[$point];

    expect($proofs)->not->toBeEmpty();

    foreach ($proofs as $proof) {
        $path = __DIR__.'/'.$proof['file'];

        expect(is_file($path))->toBeTrue("The file {$proof['file']} of the point [{$point}] is gone.");

        $source = (string) file_get_contents($path);
        $body = aiIsolationTestBody($source, $proof['test']);

        expect($body)->not->toBeNull("The test [{$proof['test']}] of the point [{$point}] is gone from {$proof['file']}.");

        $body = (string) $body;

        expect(str_contains($body, '->skip('))->toBeFalse("The test [{$proof['test']}] is skipped.")
            ->and(str_contains($body, '->todo('))->toBeFalse("The test [{$proof['test']}] is a todo.")
            ->and(str_contains($body, 'markTest'.'Skipped'))->toBeFalse("The test [{$proof['test']}] skips itself.")
            ->and(str_contains($body, 'markTest'.'Incomplete'))->toBeFalse("The test [{$proof['test']}] is incomplete.")
            ->and(aiIsolationTestReaches($body, 'a'))->toBeTrue("The test [{$proof['test']}] does not go through the company a.")
            ->and(aiIsolationTestReaches($body, 'b'))->toBeTrue("The test [{$proof['test']}] does not go through the company b.");

        // A whole file skipped, or a describe skipped around the test, takes the proof away just the same.
        expect(preg_match('/^\s*(?:pest\(\)|uses\()[^;]*->skip\(/m', $source))->toBe(0, "{$proof['file']} is skipped.")
            ->and(preg_match('/\n\}\)->skip\(/', $source))->toBe(0, "A block of {$proof['file']} is skipped.");
    }
})->with(array_keys(aiIsolationMatrix()));

test('every file of the matrix of the AI runs in the folder of the two companies', function () {
    $files = array_values(array_unique(array_merge(...array_map(
        fn (array $proofs): array => array_column($proofs, 'file'),
        array_values(aiIsolationMatrix()),
    ))));

    expect($files)->toBe([
        'AiPromptIsolationTest.php',
        'AccessKeyIsolationTest.php',
        'AiUsageIsolationTest.php',
        'AiCapIsolationTest.php',
        'MediaIsolationTest.php',
        'AiStoppedIsolationTest.php',
        'AiSettingsIsolationTest.php',
        'AiReplyDeliveryIsolationTest.php',
        'StaleAiReplyIsolationTest.php',
    ]);

    expect((string) file_get_contents(base_path('tests/Pest.php')))
        ->toMatch('/->use\(TwoTenants::class\)\s*->in\(\'Tenancy\'\)/')
        ->and((string) file_get_contents(base_path('phpunit.xml')))->toContain('<directory>tests/Tenancy</directory>');
});
