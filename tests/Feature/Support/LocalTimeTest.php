<?php

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('shows times in São Paulo by default', function () {
    expect(LocalTime::timezone())->toBe('America/Sao_Paulo');
});

it('converts a stored UTC instant to the local wall clock', function () {
    $utc = CarbonImmutable::parse('2026-11-10 02:53:00', 'UTC');

    expect(LocalTime::of($utc)->format('d/m/Y H:i'))->toBe('09/11/2026 23:53')
        ->and(LocalTime::format($utc, 'H:i'))->toBe('23:53')
        ->and(LocalTime::format(null, 'H:i'))->toBeNull();
});

it('gives the UTC instants that bound a local day', function () {
    expect(LocalTime::dayStart('2026-11-10')->format('Y-m-d H:i:s T'))->toBe('2026-11-10 03:00:00 UTC')
        ->and(LocalTime::dayEnd('2026-11-10')->format('Y-m-d H:i:s T'))->toBe('2026-11-11 02:59:59 UTC');
});

it('follows the display timezone of the company', function () {
    useDisplayTimezone('America/Manaus');

    expect(LocalTime::format(CarbonImmutable::parse('2026-11-10 02:53:00', 'UTC'), 'H:i'))->toBe('22:53');
});

it('reads the timezone of the company once and again when it changes', function () {
    useDisplayTimezone('America/Manaus');

    DB::connection('tenant')->enableQueryLog();

    expect(LocalTime::timezone())->toBe('America/Manaus')
        ->and(LocalTime::timezone())->toBe('America/Manaus')
        ->and(LocalTime::format(CarbonImmutable::parse('2026-11-10 02:53:00', 'UTC'), 'H:i'))->toBe('22:53')
        ->and(DB::connection('tenant')->getQueryLog())->toHaveCount(1);

    useDisplayTimezone('America/Recife');

    expect(LocalTime::timezone())->toBe('America/Recife');
});

it('reads the timezone of the company again on the next request', function () {
    useDisplayTimezone('America/Manaus');
    LocalTime::timezone();

    $this->get('/')->assertRedirect();

    DB::connection('tenant')->enableQueryLog();

    expect(LocalTime::timezone())->toBe('America/Manaus')
        ->and(DB::connection('tenant')->getQueryLog())->toHaveCount(1);
});

it('goes back to São Paulo outside of a company, whatever the company chose', function () {
    useDisplayTimezone('America/Manaus');

    tenancy()->end();

    expect(LocalTime::timezone())->toBe('America/Sao_Paulo');
});

it('tells the local now', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 01:00:00', 'UTC'));

    expect(LocalTime::now()->format('d/m/Y H:i'))->toBe('31/10/2026 22:00');
});
