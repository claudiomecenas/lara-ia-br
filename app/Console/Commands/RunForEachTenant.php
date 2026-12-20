<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\StringInput;
use Throwable;

/**
 * The schedule of every company: runs one command inside each ready company, one after the other.
 * A company that fails leaves one error line in the log, with its subdomain, and the others still run.
 *
 * With --local-time=HH:MM the command only runs in the companies whose local time (their display timezone)
 * is inside the 15 minutes starting at HH:MM. Scheduled every 15 minutes, that is once a day per company, at
 * that time of its own timezone: every timezone offset is a multiple of 15 minutes.
 */
#[Signature('tenants:each {comando : O comando a rodar dentro de cada empresa, com as opções dele} {--local-time= : Só nas empresas em que a hora local está nos 15 minutos que começam em HH:MM}')]
#[Description('Roda um comando dentro de cada empresa pronta; a falha de uma empresa não para as outras')]
class RunForEachTenant extends Command
{
    /**
     * How long the window of --local-time stays open: the step the schedule calls it with.
     */
    public const int WINDOW_MINUTES = 15;

    private const int MINUTES_IN_A_DAY = 1440;

    private const string NOT_DUE = 'fora do horário';

    public function handle(): int
    {
        $command = trim((string) $this->argument('comando'));

        if (! $this->getApplication()?->has(Str::before($command, ' '))) {
            $this->error("O comando [{$command}] não existe.");

            return self::FAILURE;
        }

        $localTime = $this->option('local-time');
        $windowStart = null;

        if ($localTime !== null) {
            $windowStart = $this->minuteOfDay((string) $localTime);

            if ($windowStart === null) {
                $this->error("O horário [{$localTime}] não vale: use HH:MM, de 00:00 a 23:59.");

                return self::FAILURE;
            }
        }

        // One instant for the whole round: a company at the end of the list is judged by the time the round
        // started, not by how long the companies before it took.
        $startedAt = CarbonImmutable::now();
        $done = $failed = $skipped = 0;

        foreach (Tenant::query()->ready()->orderBy('id')->get() as $tenant) {
            // The collection of the companies package is not typed by model.
            if (! $tenant instanceof Tenant) {
                continue;
            }

            $failure = $this->runInside($tenant, $command, $windowStart, $startedAt);

            if ($failure === self::NOT_DUE) {
                $skipped++;

                continue;
            }

            if ($failure === null) {
                $done++;

                continue;
            }

            $failed++;
            $this->error("Falhou na empresa {$tenant->id}: {$failure}");

            Log::error("Agenda: o comando [{$command}] falhou na empresa [{$tenant->id}]: {$failure}", [
                'empresa' => $tenant->id,
                'comando' => $command,
            ]);
        }

        $this->line("Empresas atendidas: {$done}. Empresas com falha: {$failed}.".($windowStart === null ? '' : " Fora do horário: {$skipped}."));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Runs the command inside the company and goes back to where the process was, even when it throws.
     *
     * @param  int|null  $windowStart  minute of the local day the 15 minutes start at; null runs at any time
     * @return string|null why it failed, in one line; NOT_DUE when it is not the time of the company; null when it ended well
     */
    private function runInside(Tenant $tenant, string $command, ?int $windowStart, CarbonImmutable $startedAt): ?string
    {
        $previous = tenant();

        try {
            tenancy()->initialize($tenant);

            if ($windowStart !== null && ! $this->isDue($windowStart, $startedAt->setTimezone(LocalTime::timezone()))) {
                return self::NOT_DUE;
            }

            $this->line("Empresa {$tenant->id}:");

            $exitCode = $this->getApplication()?->find(Str::before($command, ' '))->run(new StringInput($command), $this->output);

            return $exitCode === self::SUCCESS ? null : "código de saída {$exitCode}";
        } catch (Throwable $exception) {
            return Str::squish($exception::class.': '.$exception->getMessage());
        } finally {
            $this->leave($previous);
        }
    }

    /**
     * Whether the local time is inside the 15 minutes that start at the given minute of the day (a window
     * starting at 23:50 goes on past midnight).
     */
    private function isDue(int $windowStart, CarbonImmutable $localNow): bool
    {
        $elapsed = ($localNow->hour * 60 + $localNow->minute - $windowStart + self::MINUTES_IN_A_DAY) % self::MINUTES_IN_A_DAY;

        return $elapsed < self::WINDOW_MINUTES;
    }

    /**
     * "HH:MM" as the minute of the day; null when it is not a time.
     */
    private function minuteOfDay(string $time): ?int
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $time, $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    /**
     * Never lets the company that just ran stay started: a failure while leaving it is reported and the
     * next company starts from its own initialization.
     */
    private function leave(mixed $previous): void
    {
        try {
            if ($previous instanceof Tenant) {
                tenancy()->initialize($previous);

                return;
            }

            tenancy()->end();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
