<?php

/**
 * The nine points of the WhatsApp phase in which one company must not see the other, and the tests that
 * prove each one (RF-66). It follows the design of `IsolationMatrixTest.php`, which stays as it is.
 *
 * The list is fixed on purpose: renaming, removing or skipping one of these tests breaks this file, so that a
 * point never loses its proof without somebody noticing. Each entry is a file of this folder and the name of a
 * test in it.
 *
 * @return array<string, list<array{file: string, test: string}>>
 */
function whatsappIsolationMatrix(): array
{
    return [
        '1. webhook signed with the secret of a refused on the host of b' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'a webhook signed with the secret of a is refused on the host of b'],
        ],
        '2. verification code of a not valid in b' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'the verification code of a is not valid on b'],
            ['file' => 'WhatsappCredentialsIsolationTest.php', 'test' => 'the verification codes of a and b are independent'],
        ],
        '3. message received in a does not show up in b' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'a message received in a does not show up in b'],
        ],
        '4. delivery status received in a does not change the message of b' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'a delivery status received in a does not change the message of b with the same Meta id'],
        ],
        '5. media received in a only under the files root of a' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'media received in a stays only under the files root of a'],
            ['file' => 'WhatsappTokenIsolationTest.php', 'test' => 'one worker downloads the media of one company and then of the other, each with its own token'],
        ],
        '6. each company sends with its own token, also in a queued job' => [
            ['file' => 'WhatsappTokenIsolationTest.php', 'test' => 'every operation made inside a company carries the token of that company and never the one of the other'],
            ['file' => 'WhatsappTokenIsolationTest.php', 'test' => 'one worker delivers a message of one company and then one of the other, each with its own token'],
        ],
        '7. a number of a cannot be registered in b' => [
            ['file' => 'WhatsappNumberOwnershipTest.php', 'test' => 'a number of a cannot be registered in b'],
        ],
        '8. the credentials saved in a do not exist in b' => [
            ['file' => 'WhatsappCredentialsIsolationTest.php', 'test' => 'the credentials saved in a do not exist in b'],
            ['file' => 'WhatsappCredentialsIsolationTest.php', 'test' => 'each company keeps its own credentials when both have them'],
        ],
        '9. the AI trigger of a carries the address of a' => [
            ['file' => 'WhatsappWebhookIsolationTest.php', 'test' => 'the AI trigger of a carries the address of a'],
        ],
    ];
}

/**
 * The body of the test of the given name in the given source, from its declaration to the next one. A test
 * inside a `describe` block is found too, by its indentation.
 */
function whatsappIsolationTestBody(string $source, string $name): ?string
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

test('the WhatsApp matrix lists exactly the nine points of RF-66', function () {
    expect(array_keys(whatsappIsolationMatrix()))->toHaveCount(9)
        ->and(array_map(fn (string $point): int => (int) $point, array_keys(whatsappIsolationMatrix())))->toBe(range(1, 9));
});

test('each WhatsApp point still has its tests, not skipped, and each goes through the two companies', function (string $point) {
    $proofs = whatsappIsolationMatrix()[$point];

    expect($proofs)->not->toBeEmpty();

    foreach ($proofs as $proof) {
        $path = __DIR__.'/'.$proof['file'];

        expect(is_file($path))->toBeTrue("The file {$proof['file']} of the point [{$point}] is gone.");

        $source = (string) file_get_contents($path);
        $body = whatsappIsolationTestBody($source, $proof['test']);

        expect($body)->not->toBeNull("The test [{$proof['test']}] of the point [{$point}] is gone from {$proof['file']}.");

        $body = (string) $body;

        expect(str_contains($body, '->skip('))->toBeFalse("The test [{$proof['test']}] is skipped.")
            ->and(str_contains($body, '->todo('))->toBeFalse("The test [{$proof['test']}] is a todo.")
            ->and(str_contains($body, 'markTest'.'Skipped'))->toBeFalse("The test [{$proof['test']}] skips itself.")
            ->and(str_contains($body, 'markTest'.'Incomplete'))->toBeFalse("The test [{$proof['test']}] is incomplete.")
            ->and(str_contains($body, '$this->a'))->toBeTrue("The test [{$proof['test']}] does not go through the company a.")
            ->and(str_contains($body, '$this->b'))->toBeTrue("The test [{$proof['test']}] does not go through the company b.");

        // A whole file skipped, or a describe skipped around the test, takes the proof away just the same.
        expect(preg_match('/^\s*(?:pest\(\)|uses\()[^;]*->skip\(/m', $source))->toBe(0, "{$proof['file']} is skipped.")
            ->and(preg_match('/\n\}\)->skip\(/', $source))->toBe(0, "A block of {$proof['file']} is skipped.");
    }
})->with(array_keys(whatsappIsolationMatrix()));

test('every file of the WhatsApp matrix runs in the folder of the two companies', function () {
    $files = array_values(array_unique(array_merge(...array_map(
        fn (array $proofs): array => array_column($proofs, 'file'),
        array_values(whatsappIsolationMatrix()),
    ))));

    expect($files)->toHaveCount(4);

    foreach ($files as $file) {
        expect(is_file(base_path('tests/Tenancy/'.$file)))->toBeTrue("{$file} is not in tests/Tenancy.");
    }

    expect((string) file_get_contents(base_path('tests/Pest.php')))
        ->toMatch('/->use\(TwoTenants::class\)\s*->in\(\'Tenancy\'\)/');
});
