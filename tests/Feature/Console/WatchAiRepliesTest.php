<?php

use App\Jobs\DeliverWhatsappMessage;
use App\Mail\AiReplyFailedMail;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\N8n\N8nClient;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\AiReplyAlertRecipients;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Mail::fake();
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    useAiConfiguration([
        'replyAlertMinutes' => 5,
        'name' => 'Zeta',
        'replyAlertEmails' => 'dono@exemplo.invalido, agenda@exemplo.invalido',
    ]);
    $this->sdr = Stage::factory()->handledByAi()->create();
    $this->waiting = fn (string $name, int $minutes, array $attributes = []) => Conversation::factory()
        ->for($this->sdr)
        ->for(Contact::factory()->create(['name' => $name]))
        ->awaitingReplySince(now()->subMinutes($minutes))
        ->create($attributes);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('marks the late conversations and sends one email listing them all', function () {
    $ana = ($this->waiting)('Ana Exemplo', 12);
    $bia = ($this->waiting)('Bia Exemplo', 6);
    $recent = ($this->waiting)('Cris Exemplo', 2);

    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 2')->assertSuccessful();

    expect($ana->fresh()->hasAiReplyFailure())->toBeTrue()
        ->and($bia->fresh()->hasAiReplyFailure())->toBeTrue()
        ->and($recent->fresh()->hasAiReplyFailure())->toBeFalse();

    Mail::assertQueuedCount(1);
    Mail::assertQueued(AiReplyFailedMail::class, function (AiReplyFailedMail $mail) use ($ana) {
        $html = $mail->render();

        return $mail->hasTo('dono@exemplo.invalido') && $mail->hasTo('agenda@exemplo.invalido')
            && $mail->envelope()->subject === 'Zeta não respondeu a 2 leads'
            && str_contains($html, 'A IA deixou 2 leads sem resposta')
            && str_contains($html, 'Fazer a IA responder')
            && ! str_contains($html, 'Zeta')
            && count($mail->items) === 2
            && $mail->items[0]['name'] === 'Ana Exemplo'
            && $mail->items[0]['since'] === '23/11 08:48'
            && str_contains($mail->items[0]['url'], "conversa={$ana->id}")
            && str_contains($html, 'Bia Exemplo');
    });
});

it('marks a conversation whose last reply of the AI did not go out, and not one whose reply went', function () {
    $api = fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create();
    $answered = function (string $name) use ($number): Conversation {
        $conversation = Conversation::factory()->for($this->sdr)->for(Contact::factory()->create(['name' => $name]))->withWindowOpen($number)->create();
        $reply = Message::factory()->for($conversation)->ai('Zeta')->create(['delivery_status' => 'pending']);
        (new DeliverWhatsappMessage($reply->id))->handle(app(WhatsappCloudApi::class));

        return $conversation;
    };

    $sent = $answered('Bia Exemplo');
    $api->failingSend(transient: false, code: 131026);
    $failed = $answered('Ana Exemplo');

    CarbonImmutable::setTestNow('2026-11-23 12:04:00');
    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 0')->assertSuccessful();

    CarbonImmutable::setTestNow('2026-11-23 12:06:00');
    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 1')->assertSuccessful();

    expect($failed->fresh()->hasAiReplyFailure())->toBeTrue()
        ->and($sent->fresh()->hasAiReplyFailure())->toBeFalse();
});

it('uses the singular in the subject for one lead', function () {
    ($this->waiting)('Ana Exemplo', 12);

    $this->artisan('ai:watch-replies')->assertSuccessful();

    Mail::assertQueued(AiReplyFailedMail::class, fn (AiReplyFailedMail $mail) => $mail->envelope()->subject === 'Zeta não respondeu a 1 lead');
});

it('does not send again on the next run', function () {
    ($this->waiting)('Ana Exemplo', 12);

    $this->artisan('ai:watch-replies')->assertSuccessful();
    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 0')->assertSuccessful();

    Mail::assertQueuedCount(1);
});

it('marks without email when nobody is configured to receive it', function () {
    useAiConfiguration(['replyAlertEmails' => '']);
    $ana = ($this->waiting)('Ana Exemplo', 12);

    $this->artisan('ai:watch-replies')->assertSuccessful();

    expect($ana->fresh()->hasAiReplyFailure())->toBeTrue();
    Mail::assertNothingQueued();
});

it('says when the warning comes after a reply request of the team', function () {
    ($this->waiting)('Ana Exemplo', 30, ['ai_reply_requested_at' => now()->subMinutes(6)]);

    $this->artisan('ai:watch-replies')->assertSuccessful();

    Mail::assertQueued(AiReplyFailedMail::class, fn (AiReplyFailedMail $mail) => $mail->items[0]['after_request'] === true
        && str_contains($mail->render(), '(depois de um pedido de resposta)'));
});

it('does not blame an old request of an earlier wait', function () {
    ($this->waiting)('Ana Exemplo', 12, ['ai_reply_requested_at' => now()->subHours(5)]);

    $this->artisan('ai:watch-replies')->assertSuccessful();

    Mail::assertQueued(AiReplyFailedMail::class, fn (AiReplyFailedMail $mail) => $mail->items[0]['after_request'] === false
        && ! str_contains($mail->render(), 'depois de um pedido'));
});

it('is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'ai:watch-replies'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('reads the recipients ignoring spaces, empty entries and invalid addresses', function () {
    useAiConfiguration(['replyAlertEmails' => ' a@exemplo.invalido , ,nao-e-email, b@exemplo.invalido ']);

    expect(AiReplyAlertRecipients::all())->toBe(['a@exemplo.invalido', 'b@exemplo.invalido']);

    useAiConfiguration(['replyAlertEmails' => '']);
    expect(AiReplyAlertRecipients::all())->toBe([]);
});

it('marks a conversation whose automatic AI trigger failed on all three tries, as it marks any other', function () {
    useWhatsappAppSecret('seg-teste-456');
    config(['queue.default' => 'database']);
    $n8n = (new FakeN8nClient)->failing();
    app()->instance(N8nClient::class, $n8n);
    $work = fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'default', '--sleep' => 0, '--memory' => 8192]);

    signedMetaPost(route('webhooks.whatsapp', absolute: false), metaWebhookEnvelope([
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '5511999990001', 'phone_number_id' => '100000000000001'],
        'contacts' => [['profile' => ['name' => 'Ana Exemplo'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.vigia1', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']]],
    ]), 'seg-teste-456')->assertOk();

    $work();
    $this->travel(11)->seconds();
    $work();
    $this->travel(31)->seconds();
    $work();

    $conversation = Conversation::query()->whereHas('messages', fn ($messages) => $messages->where('wamid', 'wamid.vigia1'))->firstOrFail();

    expect($n8n->calls())->toHaveCount(3)
        ->and($conversation->hasAiReplyFailure())->toBeFalse();

    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 0')->assertSuccessful();

    $this->travel(5)->minutes();

    $this->artisan('ai:watch-replies')->expectsOutput('Marcadas: 1')->assertSuccessful();

    expect($conversation->fresh()?->hasAiReplyFailure())->toBeTrue()
        ->and($conversation->fresh()?->ai_reply_requested_at)->toBeNull();
    Mail::assertQueued(AiReplyFailedMail::class, fn (AiReplyFailedMail $mail): bool => count($mail->items) === 1 && $mail->items[0]['name'] === 'Ana Exemplo');
});
