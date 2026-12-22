<?php

use App\Models\AiUsage;
use App\Models\Tenant;
use App\Support\Ai\AiUsageMeter;
use App\Support\Ai\AiUsageSnapshot;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * The value `config/services.php` gives the default cap with the given variable in the environment.
 */
function defaultCapWith(string $variable): mixed
{
    $before = $_SERVER['AI_MONTHLY_CAP_DEFAULT'] ?? null;
    $_SERVER['AI_MONTHLY_CAP_DEFAULT'] = $variable;

    try {
        return (require config_path('services.php'))['ai_usage']['default_monthly_cap'];
    } finally {
        if ($before === null) {
            unset($_SERVER['AI_MONTHLY_CAP_DEFAULT']);
        } else {
            $_SERVER['AI_MONTHLY_CAP_DEFAULT'] = $before;
        }
    }
}

it('reads the default cap from the environment, 3000 when it has no value', function (string $variable, int $cap) {
    expect(defaultCapWith($variable))->toBe($cap);
})->with([
    'no value' => ['', 3000],
    'a value' => ['500', 500],
    'zero stops the AI of who has no cap of its own' => ['0', 0],
    'not a number' => ['muito', 3000],
]);

it('uses the cap of the company when it has one, and the default of the platform otherwise', function () {
    config(['services.ai_usage.default_monthly_cap' => 3000]);

    expect(AiUsageMeter::capFor('principal'))->toBe(3000)
        ->and(AiUsageMeter::current()->cap)->toBe(3000);

    setAiCap(Tenant::query()->findOrFail('principal'), 50);

    expect(AiUsageMeter::capFor('principal'))->toBe(50)
        ->and(AiUsageMeter::current()->cap)->toBe(50);
});

it('starts the month with nothing used', function () {
    $usage = AiUsageMeter::current();

    expect($usage->messages)->toBe(0)
        ->and($usage->percent)->toBe(0)
        ->and($usage->isWarning())->toBeFalse()
        ->and($usage->isAtCap())->toBeFalse();
});

it('counts in the month of the timezone of the company', function (string $timezone, string $month) {
    useDisplayTimezone($timezone);
    $this->travelTo('2027-02-01 02:30:00');

    AiUsageMeter::record(10, 5);

    expect(AiUsage::query()->sole()->month)->toBe($month);
})->with([
    'still January in São Paulo' => ['America/Sao_Paulo', '2027-01'],
    'already February in Lisbon' => ['Europe/Lisbon', '2027-02'],
]);

it('starts again from zero in the next month and keeps the one before', function () {
    $this->travelTo('2027-01-31 15:00:00');
    AiUsageMeter::record(10, 5);
    $this->travelTo('2027-02-01 15:00:00');

    expect(AiUsageMeter::current()->messages)->toBe(0)
        ->and(AiUsageMeter::record(1, 1)->messages)->toBe(1)
        ->and(AiUsage::query()->orderBy('month')->pluck('messages', 'month')->all())->toBe(['2027-01' => 1, '2027-02' => 1]);
});

it('adds each reply in a single atomic statement, so replies at the same time are never lost', function () {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        if (str_contains($query->sql, 'ai_usages')) {
            $statements[] = strtolower($query->sql);
        }
    });

    foreach (range(1, 20) as $ignored) {
        AiUsageMeter::record(100, 20);
    }

    expect($statements)->toHaveCount(20)
        ->each->toStartWith('insert into')->toContain('on conflict', 'do update', 'ai_usages.messages + 1');

    $usage = AiUsage::query()->sole();

    expect($usage->tenant_id)->toBe('principal')
        ->and($usage->messages)->toBe(20)
        ->and($usage->input_tokens)->toBe(2000)
        ->and($usage->output_tokens)->toBe(400);
});

it('gives back what is used after the reply', function () {
    AiUsageMeter::record(1, 1);

    expect(AiUsageMeter::record(1, 1)->messages)->toBe(2);
});

it('counts for no company outside of one', function () {
    tenancy()->end();

    expect(fn () => AiUsageMeter::record(1, 1))->toThrow(RuntimeException::class);
    expect(AiUsage::query()->count())->toBe(0);
});

it('knows the percentage and the thresholds', function (int $messages, int $cap, int $percent, bool $warning, bool $atCap) {
    $usage = new AiUsageSnapshot($messages, $cap);

    expect($usage->percent)->toBe($percent)
        ->and($usage->isWarning())->toBe($warning)
        ->and($usage->isAtCap())->toBe($atCap);
})->with([
    'below 80%' => [7, 10, 70, false, false],
    'exactly 80%' => [8, 10, 80, true, false],
    'rounded down, never announcing the cap early' => [2999, 3000, 99, true, false],
    'just below 80%' => [2399, 3000, 79, false, false],
    'at the cap' => [10, 10, 100, true, true],
    'past the cap' => [11, 10, 110, true, true],
    'a cap of zero' => [0, 0, 100, true, true],
]);
