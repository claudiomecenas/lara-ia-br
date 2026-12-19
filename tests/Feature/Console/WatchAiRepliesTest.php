<?php

use App\Mail\AiReplyFailedMail;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\AiReplyAlertRecipients;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    config([
        'services.ai.reply_alert_minutes' => 5,
        'services.n8n.ai_name' => 'Zeta',
        'services.ai.reply_alert_emails' => 'dono@exemplo.invalido, agenda@exemplo.invalido',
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
    config(['services.ai.reply_alert_emails' => '']);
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
    config(['services.ai.reply_alert_emails' => ' a@exemplo.invalido , ,nao-e-email, b@exemplo.invalido ']);

    expect(AiReplyAlertRecipients::all())->toBe(['a@exemplo.invalido', 'b@exemplo.invalido']);

    config(['services.ai.reply_alert_emails' => null]);
    expect(AiReplyAlertRecipients::all())->toBe([]);
});
