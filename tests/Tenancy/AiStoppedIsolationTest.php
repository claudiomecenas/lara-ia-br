<?php

use App\Actions\Ai\TurnAiOff;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Services\N8n\N8nClient;
use App\Support\TenantSettings;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);

    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, function (): void {
            turnAiOn();
            useWhatsappAppSecret();
            Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
            Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
        });
    }
});

/**
 * The names of the stages of the open conversations of the company.
 *
 * @return list<string>
 */
function openStagesIn(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => array_values(
        Conversation::query()->open()->orderBy('id')->get()->map(fn (Conversation $conversation): string => $conversation->stageLabel())->all(),
    ));
}

test('the same message goes to the team in a, with the AI off, and to the AI in b', function () {
    inTenant($this->a, fn () => turnAiOff());
    $body = metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.igual', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']]],
    ]);

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), $body, 'seg-teste-456')->assertOk();

    expect(openStagesIn($this->a))->toBe(['ATENDIMENTO'])
        ->and($this->n8n->calls())->toBe([]);

    signedMetaPost(tenantUrl($this->b, '/webhooks/whatsapp'), $body, 'seg-teste-456')->assertOk();

    expect(openStagesIn($this->b))->toBe(['SDR'])
        ->and($this->n8n->calls())->toHaveCount(1);
});

test('turning the AI off in a hands off the conversations of a and leaves b alone', function () {
    $withAi = fn () => Conversation::factory()->for(Stage::aiStage())->count(2)->create();
    inTenant($this->a, $withAi);
    inTenant($this->b, $withAi);

    expect(inTenant($this->a, fn (): int => app(TurnAiOff::class)->handle()))->toBe(2)
        ->and(openStagesIn($this->a))->toBe(['ATENDIMENTO', 'ATENDIMENTO'])
        ->and(openStagesIn($this->b))->toBe(['SDR', 'SDR'])
        ->and(inTenant($this->a, fn (): bool => TenantSettings::aiConfiguration()->enabled))->toBeFalse()
        ->and(inTenant($this->b, fn (): bool => TenantSettings::aiConfiguration()->enabled))->toBeTrue();
});
