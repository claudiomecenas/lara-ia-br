<?php

use App\Actions\Platform\PlatformActionNotAllowed;
use App\Actions\Platform\SetCompanyAiCap;
use App\Enums\AiStopReason;
use App\Enums\UserRole;
use App\Filament\Platform\Resources\Companies\Pages\ListCompanies;
use App\Jobs\HandOffOpenAiConversations;
use App\Mail\AiUsageThresholdMail;
use App\Models\AiUsage;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\TenantPolicy;
use App\Support\Ai\AiAvailability;
use App\Support\Ai\AiUsageMeter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    config(['services.ai_usage.default_monthly_cap' => 3000]);
    Mail::fake();
    Queue::fake();

    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, function (Tenant $company): void {
            turnAiOn();
            loginAs(UserRole::Administrator)->forceFill(['email' => "admin-{$company->id}@example.com"])->save();
            auth()->logout();
        });
    }
});

/**
 * Changes the cap through the action of the row, as the owner does.
 */
function changeCapOnScreen(Tenant $company, string|int|null $cap): Testable
{
    return Livewire::test(ListCompanies::class)
        ->callAction(TestAction::make('changeAiCap')->table($company), ['ai_monthly_cap' => $cap]);
}

function capIn(Tenant $company): int
{
    return inTenant($company, fn (): int => AiUsageMeter::current()->cap);
}

function recordRepliesIn(Tenant $company, int $times): void
{
    inTenant($company, function () use ($times): void {
        for ($i = 0; $i < $times; $i++) {
            AiUsageMeter::record(1, 1);
        }
    });
}

test('the owner changes the cap of a on the list, and only a follows it', function () {
    signInToPlatform(platformPerson());

    changeCapOnScreen($this->a, 50)->assertHasNoFormErrors()->assertNotified('Teto trocado');

    expect(tenant())->toBeNull()
        ->and(capIn($this->a))->toBe(50)
        ->and(capIn($this->b))->toBe(3000);
});

test('an empty field goes back to the default, and zero is a cap', function () {
    setAiCap($this->a, 50);
    signInToPlatform(platformPerson());

    changeCapOnScreen($this->a, null)->assertHasNoFormErrors();
    expect(Tenant::query()->findOrFail('a')->ai_monthly_cap)->toBeNull()
        ->and(capIn($this->a))->toBe(3000);

    changeCapOnScreen($this->a, '0')->assertHasNoFormErrors();
    expect(capIn($this->a))->toBe(0)
        ->and(inTenant($this->a, fn (): ?AiStopReason => AiAvailability::stopReason()))->toBe(AiStopReason::MonthlyCapReached);
    Queue::assertPushed(HandOffOpenAiConversations::class, 1);
});

test('a value that is not a whole number from zero up is refused in the field', function (string $value) {
    setAiCap($this->a, 50);
    signInToPlatform(platformPerson());

    changeCapOnScreen($this->a, $value)->assertHasFormErrors(['ai_monthly_cap']);

    expect(Tenant::query()->findOrFail('a')->ai_monthly_cap)->toBe(50);
})->with(['negative' => '-1', 'text' => 'abc', 'fraction' => '1.5', 'too big for the column' => '99999999999']);

test('the field starts with the cap the company has', function () {
    setAiCap($this->a, 50);
    signInToPlatform(platformPerson());

    Livewire::test(ListCompanies::class)
        ->mountAction(TestAction::make('changeAiCap')->table($this->a))
        ->assertSchemaStateSet(['ai_monthly_cap' => 50]);
});

test('the action refuses what the field would, naming the field', function (string $subdomain, int $cap, string $field) {
    Tenant::query()->create(['id' => 'pela-metade', 'name' => 'Empresa Pela Metade', 'ready_at' => null]);

    try {
        app(SetCompanyAiCap::class)->handle($subdomain, $cap);
        $this->fail('The cap was accepted.');
    } catch (PlatformActionNotAllowed $refusal) {
        expect($refusal->field)->toBe($field);
    }

    expect(Tenant::query()->whereNotNull('ai_monthly_cap')->count())->toBe(0);
})->with([
    'negative' => ['a', -1, 'teto mensal'],
    'too big' => ['a', 99999999999, 'teto mensal'],
    'company that does not exist' => ['nenhuma', 5, 'subdomínio'],
    'company not ready' => ['pela-metade', 5, 'subdomínio'],
]);

test('a cap at or below the usage hands off once, with the note of the cap', function (int $cap, int $handoffs) {
    setAiUsage($this->a, 5);
    setAiUsage($this->b, 5);

    app(SetCompanyAiCap::class)->handle('a', $cap);

    Queue::assertPushed(HandOffOpenAiConversations::class, $handoffs);
    Queue::assertNotPushed(fn (HandOffOpenAiConversations $job): bool => $job->reason !== AiStopReason::MonthlyCapReached);
    Mail::assertNotQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->hasTo('admin-b@example.com'));

    // A reply already on its way repeats nothing, and saving the same cap again changes nothing.
    recordRepliesIn($this->a, $handoffs);
    app(SetCompanyAiCap::class)->handle('a', $cap);
    Queue::assertPushed(HandOffOpenAiConversations::class, $handoffs);

    expect(AiUsage::query()->where('tenant_id', 'b')->sole()->warned_100_at)->toBeNull();
})->with(['equal to the usage' => [5, 1], 'below the usage' => [3, 1], 'above the usage' => [6, 0]]);

test('a new cap lets the warning of 80% go out again', function () {
    setAiCap($this->a, 10);
    recordRepliesIn($this->a, 8);
    Mail::assertQueuedCount(1);

    app(SetCompanyAiCap::class)->handle('a', 20);
    recordRepliesIn($this->a, 7);
    Mail::assertQueuedCount(1);

    recordRepliesIn($this->a, 1);
    Mail::assertQueuedCount(2);
    Mail::assertQueued(AiUsageThresholdMail::class, fn (AiUsageThresholdMail $mail): bool => $mail->threshold === 80
        && $mail->messages === 16 && $mail->cap === 20 && $mail->hasTo('admin-a@example.com'));
});

test('a cap above the usage brings the AI back', function () {
    setAiCap($this->a, 5);
    setAiUsage($this->a, 5);
    $stopped = fn (): bool => inTenant($this->a, fn (): bool => AiAvailability::isStopped());
    expect($stopped())->toBeTrue();

    app(SetCompanyAiCap::class)->handle('a', 6);

    expect($stopped())->toBeFalse();
});

test('a failure in the middle changes nothing and leaves no company started', function () {
    setAiCap($this->a, 10);
    setAiUsage($this->a, 5);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Fila fora do ar (inventado).'));

    expect(fn () => app(SetCompanyAiCap::class)->handle('a', 5))->toThrow(RuntimeException::class, 'Fila fora do ar');

    expect(tenant())->toBeNull()
        ->and(Tenant::query()->findOrFail('a')->ai_monthly_cap)->toBe(10);
});

test('the list says the cap of each company', function () {
    setAiCap($this->a, 50);
    signInToPlatform(platformPerson());

    Livewire::test(ListCompanies::class)
        ->assertSee('Teto mensal')
        ->assertTableColumnStateSet('ai_monthly_cap', '50', $this->a)
        ->assertTableColumnStateSet('ai_monthly_cap', 'padrão (3000)', $this->b);
});

test('only a ready company has its cap changed', function () {
    $unready = Tenant::query()->create(['id' => 'pela-metade', 'name' => 'Empresa Pela Metade', 'ready_at' => null]);
    signInToPlatform(platformPerson());

    Livewire::test(ListCompanies::class)
        ->assertActionVisible(TestAction::make('changeAiCap')->table($this->a))
        ->assertActionHidden(TestAction::make('changeAiCap')->table($unready));
});

test('the policy decides who changes the cap', function () {
    signInToPlatform(platformPerson());

    app()->bind(TenantPolicy::class, fn (): TenantPolicy => new class extends TenantPolicy
    {
        public function updateAiCap(Authenticatable $user, Tenant $tenant): bool
        {
            return false;
        }
    });

    Livewire::test(ListCompanies::class)->assertActionHidden(TestAction::make('changeAiCap')->table($this->a));
});

test('the next request of the platform is still on the central database', function () {
    signInToPlatform(platformPerson());
    changeCapOnScreen($this->a, 50);

    $this->get(platformUrl('/empresas'))->assertOk()->assertSee($this->b->name)->assertSee('padrão (3000)');

    expect(tenant())->toBeNull()
        ->and(DB::getDefaultConnection())->toBe(config('tenancy.database.central_connection'))
        ->and(inTenant($this->a, fn (): int => User::query()->count()))->toBe(1);
});
