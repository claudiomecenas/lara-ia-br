<?php

use App\Mail\AiReplyFailedMail;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\Ai\AiConfiguration;
use App\Support\TenantSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\Support\TestTenants;

/**
 * The configuration of the AI of the given company, as plain values.
 *
 * @return array<string, mixed>
 */
function aiConfigurationOf(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => get_object_vars(TenantSettings::aiConfiguration()));
}

test('the configuration of the AI stored in one company leaves the other with the defaults', function (string $writer, string $other) {
    inTenant($this->{$writer}, function (): void {
        useAiConfiguration(['name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada', 'silenceHours' => 48]);
        turnAiOn();
    });

    expect(aiConfigurationOf($this->{$writer}))
        ->toMatchArray(['enabled' => true, 'name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada', 'silenceHours' => 48])
        ->and(aiConfigurationOf($this->{$other}))->toBe(get_object_vars(AiConfiguration::defaults()));
})->with([
    'a does not reach b' => ['a', 'b'],
    'b does not reach a' => ['b', 'a'],
]);

test('each company keeps its own configuration of the AI', function () {
    inTenant($this->a, fn () => useAiConfiguration(['name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada']));
    inTenant($this->b, fn () => useAiConfiguration(['name' => 'Rui Inventado', 'companyText' => 'Escola Inventada']));
    inTenant($this->a, fn () => turnAiOn());

    expect(aiConfigurationOf($this->a))->toMatchArray(['enabled' => true, 'name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada'])
        ->and(aiConfigurationOf($this->b))->toMatchArray(['enabled' => false, 'name' => 'Rui Inventado', 'companyText' => 'Escola Inventada']);
});

/**
 * Leaves in the given company one conversation where the AI spoke last, the given hours ago.
 */
function leadSilentFor(Tenant $tenant, int $hours): int
{
    return inTenant($tenant, function () use ($hours): int {
        ClosingReason::factory()->create(['name' => 'Sem resposta']);

        $conversation = Conversation::factory()
            ->for(Stage::factory()->handledByAi()->create())
            ->create(['last_message_at' => now()->subHours($hours)]);

        Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours($hours)]);

        return $conversation->id;
    });
}

/**
 * Leaves in the given company one lead waiting for the AI for the given minutes.
 */
function leadWaitingFor(Tenant $tenant, int $minutes, string $name): int
{
    return inTenant($tenant, fn (): int => Conversation::factory()
        ->for(Stage::factory()->handledByAi()->create())
        ->for(Contact::factory()->create(['name' => $name]))
        ->awaitingReplySince(CarbonImmutable::now()->subMinutes($minutes))
        ->create()
        ->id);
}

describe('the scheduled commands follow the configuration of each company', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow('2026-11-23 12:00:00');
        Mail::fake();

        // The company of `tests/Feature` also lives in the central database: here only `a` and `b` are ready.
        Tenant::query()->whereKey(TestTenants::PRINCIPAL)->update(['ready_at' => null]);
    });

    afterEach(fn () => CarbonImmutable::setTestNow());

    test('ai:close-silent closes by the hours of silence of each company', function () {
        inTenant($this->a, fn () => useAiConfiguration(['silenceHours' => 1]));
        inTenant($this->b, fn () => useAiConfiguration(['silenceHours' => 48]));
        $inA = leadSilentFor($this->a, 2);
        $inB = leadSilentFor($this->b, 2);

        expect(Artisan::call('tenants:each ai:close-silent'))->toBe(0)
            ->and(inTenant($this->a, fn (): bool => Conversation::query()->findOrFail($inA)->isOpen()))->toBeFalse()
            ->and(inTenant($this->b, fn (): bool => Conversation::query()->findOrFail($inB)->isOpen()))->toBeTrue();
    });

    test('ai:watch-replies marks by the minutes of each company', function () {
        inTenant($this->a, fn () => useAiConfiguration(['replyAlertMinutes' => 2]));
        inTenant($this->b, fn () => useAiConfiguration(['replyAlertMinutes' => 30]));
        $inA = leadWaitingFor($this->a, 3, 'Lead de A');
        $inB = leadWaitingFor($this->b, 3, 'Lead de B');

        expect(Artisan::call('tenants:each ai:watch-replies'))->toBe(0)
            ->and(inTenant($this->a, fn (): bool => Conversation::query()->findOrFail($inA)->hasAiReplyFailure()))->toBeTrue()
            ->and(inTenant($this->b, fn (): bool => Conversation::query()->findOrFail($inB)->hasAiReplyFailure()))->toBeFalse()
            ->and(inTenant($this->a, fn (): bool => Message::query()
                ->where('conversation_id', $inA)
                ->where('body', 'A IA não respondeu ao lead há mais de 2 minutos')
                ->exists()))->toBeTrue();
    });

    test('the e-mail of ai:watch-replies goes only to the addresses of the company of the lead', function () {
        inTenant($this->a, fn () => useAiConfiguration(['name' => 'Lia Inventada', 'replyAlertEmails' => 'ana@example.com, bia@example.com']));
        inTenant($this->b, fn () => useAiConfiguration(['name' => 'Rui Inventado', 'replyAlertEmails' => 'caio@example.com']));
        leadWaitingFor($this->a, 12, 'Lead de A');
        leadWaitingFor($this->b, 12, 'Lead de B');

        expect(Artisan::call('tenants:each ai:watch-replies'))->toBe(0);

        $recipients = [];

        foreach (Mail::queued(AiReplyFailedMail::class) as $mail) {
            $recipients[$mail->items[0]['name']] = array_column($mail->to, 'address');
        }

        expect($recipients)->toBe([
            'Lead de A' => ['ana@example.com', 'bia@example.com'],
            'Lead de B' => ['caio@example.com'],
        ]);
    });
});
