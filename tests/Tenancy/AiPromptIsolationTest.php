<?php

use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\Ai\SegmentCatalog;

/**
 * Configures the AI of the company and returns what the API of its host hands over about one of its conversations.
 *
 * @param  array<string, mixed>  $configuration
 * @return array{id: int, headers: array<string, string>}
 */
function companyWithAi(Tenant $tenant, array $configuration, string $timezone): array
{
    return inTenant($tenant, function () use ($configuration, $timezone): array {
        useAiConfiguration($configuration);
        useDisplayTimezone($timezone);

        $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

        return ['id' => $conversation->id, 'headers' => ['X-Ai-Access-Key' => aiAccessKeyFor($conversation)]];
    });
}

test('each company hands over its own prompt, timezone and ai block', function () {
    $companies = [
        'a' => ['name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada', 'businessHours' => 'das 18h às 23h', 'googleReviewsUrl' => 'https://example.com/de-a'],
        'b' => ['name' => 'Rui Inventado', 'companyText' => 'Escola Inventada', 'businessHours' => 'das 8h às 12h', 'googleReviewsUrl' => 'https://example.com/de-b'],
    ];
    $timezones = ['a' => 'America/Manaus', 'b' => 'America/Noronha'];
    $calls = [];

    foreach ($companies as $company => $configuration) {
        $calls[$company] = companyWithAi($this->{$company}, $configuration, $timezones[$company]);
    }

    foreach (['a' => 'b', 'b' => 'a'] as $company => $neighbour) {
        $response = $this->getJson(
            tenantUrl($this->{$company}, "/api/integrations/conversations/{$calls[$company]['id']}"),
            $calls[$company]['headers'],
        )
            ->assertOk()
            ->assertJsonPath('timezone', $timezones[$company])
            ->assertJsonPath('ai', [
                'name' => $companies[$company]['name'],
                'google_reviews_url' => $companies[$company]['googleReviewsUrl'],
                'business_hours' => $companies[$company]['businessHours'],
            ]);

        foreach (array_keys($companies[$company]) as $field) {
            expect($response->json('prompt'))
                ->toContain($companies[$company][$field])
                ->not->toContain($companies[$neighbour][$field]);
        }
    }
});

test('each company of a different segment gets the text of its own segment', function () {
    $segments = ['a' => 'barbearia', 'b' => 'floricultura'];
    $prompts = [];

    foreach ($segments as $company => $segment) {
        $call = companyWithAi($this->{$company}, ['segment' => $segment], 'America/Sao_Paulo');

        $prompts[$company] = (string) $this->getJson(
            tenantUrl($this->{$company}, "/api/integrations/conversations/{$call['id']}"),
            $call['headers'],
        )->assertOk()->json('prompt');
    }

    foreach (['a' => 'b', 'b' => 'a'] as $company => $neighbour) {
        $own = SegmentCatalog::find($segments[$company])?->prompt;
        $other = SegmentCatalog::find($segments[$neighbour])?->prompt;

        expect($own)->not->toBeEmpty()
            ->and($other)->not->toBeEmpty()
            ->and($prompts[$company])->toContain((string) $own)->not->toContain((string) $other);
    }
});
