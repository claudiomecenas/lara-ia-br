<?php

use App\Enums\AiStopReason;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Jobs\HandOffOpenAiConversations;
use App\Mail\AiUsageThresholdMail;
use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Ai\AiAvailability;
use App\Support\Ai\AiUsageMeter;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    useIntegrationSecret();
    $this->company = Tenant::query()->findOrFail('principal');
    setAiCap($this->company, 10);

    $person = function (UserRole $role): User {
        $user = loginAs($role);
        auth()->logout();

        return $user;
    };
    $this->attendant = $person(UserRole::Attendant);
    $this->manager = $person(UserRole::Manager);
    $this->administrator = $person(UserRole::Administrator);
    $this->superAdmin = $person(UserRole::SuperAdmin);

    $this->ai = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->human = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->conversation = Conversation::factory()->for($this->ai)->create();
    $this->lead = Message::factory()->for($this->conversation)->create();

    $this->reply = fn (): TestResponse => $this->postJson(
        "/api/integrations/conversations/{$this->conversation->id}/ai-messages",
        ['body' => 'Olá! Sou a IA.', 'message_id' => $this->lead->id],
        integrationHeaders(),
    );
    $this->mailsOf = fn (int $threshold): int => Mail::queued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->threshold === $threshold)->count();
});

it('warns at 80%, stops at 100% and hands off once, whatever arrives after', function () {
    setAiUsage($this->company, 6);

    ($this->reply)()->assertCreated();
    Mail::assertNothingQueued();

    // The 8th reply: one e-mail for each person from Administrador up.
    ($this->reply)()->assertCreated();
    Mail::assertQueuedCount(2);

    foreach ([$this->administrator, $this->superAdmin] as $person) {
        Mail::assertQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->hasTo($person->email)
            && $mail->threshold === 80 && $mail->messages === 8 && $mail->cap === 10);
    }

    foreach ([$this->attendant, $this->manager] as $person) {
        Mail::assertNotQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->hasTo($person->email));
    }

    ($this->reply)()->assertCreated();
    Mail::assertQueuedCount(2);
    Queue::assertNotPushed(HandOffOpenAiConversations::class);

    // The 10th reaches the cap.
    ($this->reply)()->assertCreated();
    expect(($this->mailsOf)(80))->toBe(2)
        ->and(($this->mailsOf)(100))->toBe(2);
    Queue::assertPushed(HandOffOpenAiConversations::class, 1);
    Queue::assertPushed(fn (HandOffOpenAiConversations $job): bool => $job->reason === AiStopReason::MonthlyCapReached);

    // The 11th was already on its way: recorded and counted, with nothing repeated.
    ($this->reply)()->assertCreated();
    expect(AiUsageMeter::current()->messages)->toBe(11);
    Mail::assertQueuedCount(4);
    Queue::assertPushed(HandOffOpenAiConversations::class, 1);
});

it('sends only the warning of the cap when one reply crosses both thresholds', function () {
    setAiCap($this->company, 1);

    ($this->reply)()->assertCreated();

    expect(($this->mailsOf)(80))->toBe(0)
        ->and(($this->mailsOf)(100))->toBe(2);
    Queue::assertPushed(HandOffOpenAiConversations::class, 1);

    ($this->reply)()->assertCreated();
    Mail::assertQueuedCount(2);
});

it('hands off even with nobody to warn', function () {
    User::query()->whereKey([$this->administrator->id, $this->superAdmin->id])->get()->each(fn (User $user) => $user->syncRoles([]));
    setAiUsage($this->company, 9);

    ($this->reply)()->assertCreated();

    Mail::assertNothingQueued();
    Queue::assertPushed(HandOffOpenAiConversations::class, 1);
});

it('leaves no mark when the warning cannot be queued, so the next reply tries again', function () {
    setAiUsage($this->company, 9);
    $fake = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Fila fora do ar (inventado).'));

    ($this->reply)()->assertCreated();

    expect(AiUsage::query()->sole()->only(['messages', 'warned_80_at', 'warned_100_at']))
        ->toBe(['messages' => 10, 'warned_80_at' => null, 'warned_100_at' => null]);

    Mail::swap($fake);
    ($this->reply)()->assertCreated();

    expect(($this->mailsOf)(100))->toBe(2);
});

it('refuses to look at the usage of a company that is not the started one', function () {
    expect(fn () => AiUsageMeter::evaluateThresholds('outra'))->toThrow(RuntimeException::class);
});

it('says why the AI is stopped, the switch first', function () {
    expect(AiAvailability::stopReason())->toBeNull();

    setAiUsage($this->company, 10);
    expect(AiAvailability::stopReason())->toBe(AiStopReason::MonthlyCapReached);

    turnAiOff();
    expect(AiAvailability::stopReason())->toBe(AiStopReason::Disabled);
});

it('answers again when the cap goes above the usage', function () {
    setAiUsage($this->company, 10);
    setAiCap($this->company, 11);

    expect(AiAvailability::isStopped())->toBeFalse();
});

it('goes back to the AI in the next month, and what was handed off stays with the team', function () {
    useWhatsappAppSecret();
    $this->travelTo('2027-01-31 15:00:00');
    setAiUsage($this->company, 9);
    ($this->reply)()->assertCreated();
    app()->call([Queue::pushed(HandOffOpenAiConversations::class)->sole(), 'handle']);

    $receive = fn (string $phone): TestResponse => signedMetaPost('/webhooks/whatsapp', metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => $phone]],
        'messages' => [['from' => $phone, 'id' => 'wamid.'.$phone, 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']]],
    ]), 'seg-teste-456')->assertOk();
    $stageOf = fn (string $phone): int => Conversation::query()->whereRelation('contact', 'phone', '+'.$phone)->sole()->stage_id;

    $receive('5511999990001');
    expect($stageOf('5511999990001'))->toBe($this->human->id);

    // Still January in São Paulo.
    $this->travelTo('2027-02-01 02:30:00');
    $receive('5511999990002');
    expect($stageOf('5511999990002'))->toBe($this->human->id);

    $this->travelTo('2027-02-01 03:30:00');
    $receive('5511999990003');

    expect($stageOf('5511999990003'))->toBe($this->ai->id)
        ->and($this->conversation->refresh()->stage_id)->toBe($this->human->id)
        ->and($this->conversation->messages()->where('type', MessageType::Note)->sole()->body)->toBe(AiStopReason::MonthlyCapReached->note());
});

it('writes the usage in the e-mail, without the name of the product written by hand', function (int $threshold, int $messages, string $expected) {
    config(['app.name' => 'Produto Inventado']);
    $mail = new AiUsageThresholdMail($threshold, $messages, 10);

    $mail->assertHasSubject("[Produto Inventado] {$expected}");
    $mail->assertSeeInHtml("{$messages} de 10");
    $mail->assertSeeInHtml('A equipe continua atendendo');
})->with([
    [80, 8, 'A IA usou 80% do teto mensal de mensagens'],
    [100, 10, 'A IA parou: teto mensal de mensagens atingido'],
]);
