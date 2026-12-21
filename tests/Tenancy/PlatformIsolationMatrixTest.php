<?php

/**
 * The seven points in which the platform and the companies must not cross, and the tests that prove each one
 * (RF-41 of the phase of the owner's access). It follows the design of `IsolationMatrixTest.php`, which stays as
 * it is, together with the one of the WhatsApp phase.
 *
 * The list is fixed on purpose: renaming, removing or skipping one of these tests breaks this file, so that a
 * point never loses its proof without somebody noticing. Each entry is a file of this folder and the name of a
 * test in it.
 *
 * @return array<string, list<array{file: string, test: string}>>
 */
function platformIsolationMatrix(): array
{
    return [
        '1. platform panel answers 404 on the hosts of a and b' => [
            ['file' => 'PlatformIsolationTest.php', 'test' => 'the platform panel answers 404 on the hosts of a and b'],
        ],
        '2. person of a does not enter the platform panel' => [
            ['file' => 'PlatformIsolationTest.php', 'test' => 'a person of a does not enter the platform panel, not even with the same e-mail and password'],
        ],
        '3. platform person does not enter the panel of a' => [
            ['file' => 'PlatformIsolationTest.php', 'test' => 'the platform person does not enter the panel of a'],
        ],
        '4. session of one side worth nothing on the other' => [
            ['file' => 'PlatformIsolationTest.php', 'test' => 'the platform session is worth nothing on a and the session of a is worth nothing on the central domain'],
        ],
        '5. company created on the screen touches neither a nor b' => [
            ['file' => 'CreateCompanyDeliveryTest.php', 'test' => 'creating a company on the screen creates only it, ready, with the first person as Super Admin, and touches neither a nor b'],
        ],
        '6. password and secret of the delivery out of the log and of the session' => [
            ['file' => 'CreateCompanyDeliveryTest.php', 'test' => 'the password and the secret of the delivery stay out of the log and of the session'],
        ],
        '7. Livewire update of each panel refused on the host of the other' => [
            ['file' => 'PlatformIsolationTest.php', 'test' => 'each Livewire update is refused on the host of the other'],
        ],
    ];
}

/**
 * The body of the test of the given name in the given source, from its declaration to the next one.
 */
function platformIsolationTestBody(string $source, string $name): ?string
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

test('the platform matrix lists exactly the seven points of RF-41', function () {
    expect(array_map(fn (string $point): int => (int) $point, array_keys(platformIsolationMatrix())))->toBe(range(1, 7));
});

test('each platform point still has its tests, not skipped, and each goes through the two companies', function (string $point) {
    $proofs = platformIsolationMatrix()[$point];

    expect($proofs)->not->toBeEmpty();

    foreach ($proofs as $proof) {
        $path = __DIR__.'/'.$proof['file'];

        expect(is_file($path))->toBeTrue("The file {$proof['file']} of the point [{$point}] is gone.");

        $source = (string) file_get_contents($path);
        $body = platformIsolationTestBody($source, $proof['test']);

        expect($body)->not->toBeNull("The test [{$proof['test']}] of the point [{$point}] is gone from {$proof['file']}.");

        $body = (string) $body;

        expect(str_contains($body, '->skip('))->toBeFalse("The test [{$proof['test']}] is skipped.")
            ->and(str_contains($body, '->todo('))->toBeFalse("The test [{$proof['test']}] is a todo.")
            ->and(str_contains($body, 'markTest'.'Skipped'))->toBeFalse("The test [{$proof['test']}] skips itself.")
            ->and(str_contains($body, 'markTest'.'Incomplete'))->toBeFalse("The test [{$proof['test']}] is incomplete.")
            ->and(str_contains($body, '$this->a'))->toBeTrue("The test [{$proof['test']}] does not go through the company a.")
            ->and(str_contains($body, '$this->b'))->toBeTrue("The test [{$proof['test']}] does not go through the company b.")
            ->and(preg_match('/platformUrl\(|centralUrl\(|tryPlatform\(|browserOnNewCompany\(|platformPerson\(/', $body))
            ->toBe(1, "The test [{$proof['test']}] does not go through the platform.");

        // A whole file skipped, or a describe skipped around the test, takes the proof away just the same.
        expect(preg_match('/^\s*(?:pest\(\)|uses\()[^;]*->skip\(/m', $source))->toBe(0, "{$proof['file']} is skipped.")
            ->and(preg_match('/\n\}\)->skip\(/', $source))->toBe(0, "A block of {$proof['file']} is skipped.");
    }
})->with(array_keys(platformIsolationMatrix()));

test('every file of the platform matrix runs in the folder of the two companies', function () {
    $files = array_values(array_unique(array_merge(...array_map(
        fn (array $proofs): array => array_column($proofs, 'file'),
        array_values(platformIsolationMatrix()),
    ))));

    expect($files)->toBe(['PlatformIsolationTest.php', 'CreateCompanyDeliveryTest.php']);

    foreach ($files as $file) {
        expect(is_file(base_path('tests/Tenancy/'.$file)))->toBeTrue("{$file} is not in tests/Tenancy.");
    }

    expect((string) file_get_contents(base_path('tests/Pest.php')))
        ->toMatch('/->use\(TwoTenants::class\)\s*->in\(\'Tenancy\'\)/')
        ->and((string) file_get_contents(base_path('phpunit.xml')))->toContain('<directory>tests/Tenancy</directory>');
});
