<?php

use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\LocalTime;
use App\Support\TenantSettings;
use Carbon\CarbonImmutable;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 | The same UTC instant read in two companies. 2026-11-10 02:53 UTC is 23:53 of the 9th in São Paulo and
 | 22:53 of the 9th in Manaus.
 */

/**
 * Starts the given company and signs a new Super Admin of it in, with a session of its own.
 */
function signInForTimezone(Tenant $tenant): void
{
    auth()->forgetGuards();
    session()->flush();
    tenancy()->initialize($tenant);

    loginAsSuperAdmin();
}

/**
 * Opens a conversation with the AI in the started company, last moved at the given instant, and returns its id.
 */
function conversationMovedAt(CarbonImmutable $at): int
{
    return Conversation::factory()
        ->for(Contact::factory()->create())
        ->for(Stage::factory()->handledByAi()->create())
        ->create(['last_message_at' => $at])
        ->id;
}

beforeEach(function () {
    $this->late = CarbonImmutable::parse('2026-11-10 02:53:00', 'UTC');

    inTenant($this->a, fn () => useDisplayTimezone('America/Sao_Paulo'));
    inTenant($this->b, fn () => useDisplayTimezone('America/Manaus'));
});

test('the panel of each company shows the same instant in the timezone of that company', function () {
    signInForTimezone($this->a);
    $inA = conversationMovedAt($this->late);

    signInForTimezone($this->b);
    $inB = conversationMovedAt($this->late);

    signInForTimezone($this->a);

    expect(FilamentTimezone::get())->toBe('America/Sao_Paulo')
        ->and(LocalTime::format($this->late, 'd/m/Y H:i'))->toBe('09/11/2026 23:53');

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('last_message_at', '09/11/2026 23:53', Conversation::query()->findOrFail($inA));

    $this->get(ListConversations::getUrl())->assertOk()->assertSee('09/11/2026 23:53')->assertDontSee('09/11/2026 22:53');

    signInForTimezone($this->b);

    expect(FilamentTimezone::get())->toBe('America/Manaus')
        ->and(LocalTime::format($this->late, 'd/m/Y H:i'))->toBe('09/11/2026 22:53');

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('last_message_at', '09/11/2026 22:53', Conversation::query()->findOrFail($inB));

    $this->get(ListConversations::getUrl())->assertOk()->assertSee('09/11/2026 22:53')->assertDontSee('09/11/2026 23:53');

    // Back in the first company, in the same process: nothing of the other one stays behind.
    signInForTimezone($this->a);

    expect(FilamentTimezone::get())->toBe('America/Sao_Paulo')
        ->and(Conversation::query()->findOrFail($inA)->formattedLastActivity())->toBe('09/11/2026');

    $this->get(ListConversations::getUrl())->assertOk()->assertSee('09/11/2026 23:53')->assertDontSee('09/11/2026 22:53');
});

test('the now of the conversation state carries the offset of each company', function () {
    $this->travelTo($this->late);

    $ids = [];

    foreach ([$this->a, $this->b] as $tenant) {
        $ids[$tenant->id] = inTenant($tenant, function (): int {
            useIntegrationSecret();

            return conversationMovedAt(CarbonImmutable::now('UTC'));
        });
    }

    $this->getJson(tenantUrl($this->a, "/api/integrations/conversations/{$ids[$this->a->id]}"), integrationHeaders())
        ->assertOk()
        ->assertJsonPath('now', '2026-11-09T23:53:00-03:00');

    $this->getJson(tenantUrl($this->b, "/api/integrations/conversations/{$ids[$this->b->id]}"), integrationHeaders())
        ->assertOk()
        ->assertJsonPath('now', '2026-11-09T22:53:00-04:00');

    $this->getJson(tenantUrl($this->a, "/api/integrations/conversations/{$ids[$this->a->id]}"), integrationHeaders())
        ->assertOk()
        ->assertJsonPath('now', '2026-11-09T23:53:00-03:00');
});

test('a company without a stored timezone reads São Paulo, and so does the code outside of any company', function () {
    inTenant($this->a, fn () => DB::table('settings')->where('key', TenantSettings::DISPLAY_TIMEZONE)->delete());

    expect(inTenant($this->a, fn (): string => LocalTime::timezone()))->toBe('America/Sao_Paulo')
        ->and(inTenant($this->a, fn (): string => FilamentTimezone::get()))->toBe('America/Sao_Paulo')
        ->and(inTenant($this->b, fn (): string => LocalTime::timezone()))->toBe('America/Manaus')
        ->and(inTenant($this->b, fn (): string => FilamentTimezone::get()))->toBe('America/Manaus')
        ->and(tenant())->toBeNull()
        ->and(LocalTime::timezone())->toBe('America/Sao_Paulo')
        ->and(FilamentTimezone::get())->toBe('America/Sao_Paulo')
        ->and(LocalTime::format($this->late, 'H:i'))->toBe('23:53');
});

test('a timezone changed in a company is read on the next call, and only there', function () {
    expect(inTenant($this->a, function (): array {
        $before = LocalTime::format($this->late, 'H:i');

        useDisplayTimezone('America/Recife');
        $recife = LocalTime::timezone();

        useDisplayTimezone('America/Rio_Branco');

        return [$before, $recife, LocalTime::format($this->late, 'H:i'), FilamentTimezone::get()];
    }))->toBe(['23:53', 'America/Recife', '21:53', 'America/Rio_Branco'])
        ->and(inTenant($this->b, fn (): ?string => LocalTime::format($this->late, 'H:i')))->toBe('22:53');
});

test('the display timezone no longer comes from the environment or from the configuration', function () {
    config(['app.display_timezone' => 'Asia/Tokyo', 'services.ai.timezone' => 'Asia/Tokyo']);

    expect(inTenant($this->b, fn (): string => LocalTime::timezone()))->toBe('America/Manaus')
        ->and(LocalTime::timezone())->toBe('America/Sao_Paulo')
        ->and(require config_path('app.php'))->not->toHaveKey('display_timezone')
        ->and((require config_path('services.php'))['ai'])->not->toHaveKey('timezone');

    foreach (['.env.example', 'phpunit.xml', 'config/app.php', 'config/services.php', 'routes/console.php'] as $file) {
        expect(file_get_contents(base_path($file)))->not->toContain('APP_DISPLAY_TIMEZONE');
    }
});
