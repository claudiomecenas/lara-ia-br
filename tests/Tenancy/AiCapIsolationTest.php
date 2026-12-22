<?php

use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Enums\AiStopReason;
use App\Enums\UserRole;
use App\Jobs\DeliverWhatsappMessage;
use App\Jobs\HandOffOpenAiConversations;
use App\Mail\AiUsageThresholdMail;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use App\Support\Ai\AiAvailability;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Mail::fake();
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);

    foreach ([$this->a, $this->b] as $tenant) {
        setAiCap($tenant, 10);
        inTenant($tenant, function (Tenant $company): void {
            turnAiOn();
            useWhatsappToken();
            useWhatsappAppSecret();
            Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
            Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
            $user = loginAs(UserRole::Administrator);
            $user->forceFill(['email' => "admin-{$company->id}@example.com"])->save();
            auth()->logout();
        });
    }
});

/**
 * The names of the stages of the open conversations of the company.
 *
 * @return list<string>
 */
function openStagesUnderCap(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => array_values(
        Conversation::query()->open()->orderBy('id')->get()->map(fn (Conversation $conversation): string => $conversation->stageLabel())->all(),
    ));
}

/**
 * Records one reply of the AI in a new conversation of the company, which stays with the AI.
 */
function recordReplyIn(Tenant $tenant): void
{
    inTenant($tenant, fn () => app(RecordAiMessage::class)->handle(
        Conversation::factory()->for(Stage::aiStage())->create(), 'Olá! Sou a IA.', 'Lia Inventada',
    ));
}

test('the reply that reaches the cap of a hands off a, warns the administrators of a and leaves b alone', function () {
    Queue::fake([DeliverWhatsappMessage::class]);
    setAiUsage($this->a, 8);
    setAiUsage($this->b, 6);

    recordReplyIn($this->b);
    recordReplyIn($this->a);
    recordReplyIn($this->a);

    expect(openStagesUnderCap($this->a))->toBe(['ATENDIMENTO', 'ATENDIMENTO'])
        ->and(openStagesUnderCap($this->b))->toBe(['SDR'])
        ->and(inTenant($this->a, fn (): ?AiStopReason => AiAvailability::stopReason()))->toBe(AiStopReason::MonthlyCapReached)
        ->and(inTenant($this->b, fn (): ?AiStopReason => AiAvailability::stopReason()))->toBeNull();

    Mail::assertQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->hasTo('admin-a@example.com'));
    Mail::assertNotQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->hasTo('admin-b@example.com'));
});

test('at the cap of a, a new conversation of a goes to the team without calling the n8n, and b goes on with the AI', function () {
    setAiUsage($this->a, 10);
    setAiUsage($this->b, 9);
    $body = metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.igual', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']]],
    ]);

    signedMetaPost(tenantUrl($this->a, '/webhooks/whatsapp'), $body, 'seg-teste-456')->assertOk();

    expect(openStagesUnderCap($this->a))->toBe(['ATENDIMENTO'])
        ->and($this->n8n->calls())->toBe([]);

    signedMetaPost(tenantUrl($this->b, '/webhooks/whatsapp'), $body, 'seg-teste-456')->assertOk();

    expect(openStagesUnderCap($this->b))->toBe(['SDR'])
        ->and($this->n8n->calls())->toHaveCount(1);
});

test('the team of a sends as always at the cap', function () {
    Queue::fake();
    setAiUsage($this->a, 10);

    $message = inTenant($this->a, function (): int {
        $user = loginAs(UserRole::Attendant);
        $conversation = Conversation::factory()
            ->for(Stage::query()->where('handled_by_ai', false)->firstOrFail())
            ->assignedTo($user)
            ->withWindowOpen(WhatsappNumber::factory()->default()->create())
            ->create();

        return app(SendAgentMessage::class)->handle($conversation, $user, 'Olá, tudo bem?')->id;
    });

    Queue::assertPushed(fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message);
    Queue::assertNotPushed(HandOffOpenAiConversations::class);
});
