<?php

namespace App\Support\Ai;

use App\Enums\AiStopReason;
use App\Jobs\HandOffOpenAiConversations;
use App\Mail\AiUsageThresholdMail;
use App\Models\AiUsage;
use App\Models\Tenant;
use App\Support\LocalTime;
use App\Support\RoleHierarchy;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Counts the AI messages and the tokens each company uses in a month, in the central database, and knows its cap.
 *
 * It works for the started company, and the month is the one of its display timezone. A reply is added by a single
 * statement, with no reading before it, so replies recorded at the same time are never lost. The two marks of the
 * month (`warned_80_at` and `warned_100_at`) make each warning, and the handoff at the cap, happen once.
 */
final class AiUsageMeter
{
    /**
     * Adds one message of the AI and its tokens to the month of the started company, and warns when it crosses a
     * threshold of the cap.
     */
    public static function record(int $inputTokens, int $outputTokens): AiUsageSnapshot
    {
        $company = self::startedCompany();
        $now = now();

        $row = self::connection()->selectOne(
            <<<'SQL'
                insert into ai_usages (tenant_id, month, messages, input_tokens, output_tokens, created_at, updated_at)
                values (?, ?, 1, ?, ?, ?, ?)
                on conflict (tenant_id, month) do update set
                    messages = ai_usages.messages + 1,
                    input_tokens = ai_usages.input_tokens + excluded.input_tokens,
                    output_tokens = ai_usages.output_tokens + excluded.output_tokens,
                    updated_at = excluded.updated_at
                returning messages
                SQL,
            [$company, self::month(), $inputTokens, $outputTokens, $now, $now],
            useReadPdo: false,
        );

        $usage = new AiUsageSnapshot((int) $row->messages, self::capFor($company));

        if ($usage->isWarning()) {
            self::evaluateThresholds($company);
        }

        return $usage;
    }

    /**
     * What the started company used in its current month.
     */
    public static function current(): AiUsageSnapshot
    {
        $company = self::startedCompany();

        $messages = AiUsage::query()->where('tenant_id', $company)->where('month', self::month())->value('messages');

        return new AiUsageSnapshot((int) $messages, self::capFor($company));
    }

    /**
     * The monthly cap of the company: its own, or the default of the platform.
     */
    public static function capFor(string $tenantId): int
    {
        return Tenant::query()->whereKey($tenantId)->value('ai_monthly_cap') ?? self::defaultCap();
    }

    public static function defaultCap(): int
    {
        return (int) config('services.ai_usage.default_monthly_cap');
    }

    /**
     * Warns the administrators of the started company of the threshold its usage reached and, at the cap, queues
     * the handoff of the conversations the AI has. Does nothing for a threshold already marked in the month.
     *
     * Reaching the cap marks both thresholds and sends only the warning of the cap. The marks and what they guard
     * go in one central transaction, where the queue is too: when queuing fails the marks are undone, and the next
     * reply tries again.
     */
    public static function evaluateThresholds(string $tenantId): void
    {
        self::ensureStarted($tenantId);

        $usage = self::current();

        if (! $usage->isWarning()) {
            return;
        }

        self::connection()->transaction(function () use ($tenantId, $usage): void {
            $warned80 = self::mark($tenantId, 'warned_80_at');

            if (! $usage->isAtCap()) {
                if ($warned80) {
                    self::warn(AiUsageSnapshot::WARNING_PERCENT, $usage);
                }

                return;
            }

            if (self::mark($tenantId, 'warned_100_at')) {
                self::warn(100, $usage);
                HandOffOpenAiConversations::dispatch(AiStopReason::MonthlyCapReached);
            }
        });
    }

    /**
     * Forgets the warnings the started company got in its current month: the cap they were about has changed.
     */
    public static function resetWarnings(string $tenantId): void
    {
        self::ensureStarted($tenantId);

        AiUsage::query()
            ->where('tenant_id', $tenantId)
            ->where('month', self::month())
            ->update(['warned_80_at' => null, 'warned_100_at' => null]);
    }

    /**
     * Takes the mark of a threshold in the current month. Of two replies at the same time only one gets it.
     */
    private static function mark(string $tenantId, string $column): bool
    {
        $month = self::month();

        // A cap of zero is reached with nothing used yet, when the month still has no row.
        AiUsage::query()->insertOrIgnore(['tenant_id' => $tenantId, 'month' => $month, 'created_at' => now(), 'updated_at' => now()]);

        return AiUsage::query()
            ->where('tenant_id', $tenantId)
            ->where('month', $month)
            ->whereNull($column)
            ->update([$column => now()]) === 1;
    }

    /**
     * One e-mail for each person, so nobody sees the address of the others.
     */
    private static function warn(int $threshold, AiUsageSnapshot $usage): void
    {
        foreach (RoleHierarchy::administratorsAndAbove()->get() as $person) {
            Mail::to($person)->queue(new AiUsageThresholdMail($threshold, $usage->messages, $usage->cap));
        }
    }

    /**
     * The people to warn and the month are the ones of the started company: another one would get them wrong.
     *
     * @throws RuntimeException when the company is not the started one
     */
    private static function ensureStarted(string $tenantId): void
    {
        if (self::startedCompany() !== $tenantId) {
            throw new RuntimeException('Só o uso da empresa iniciada pode ser avaliado.');
        }
    }

    /**
     * The current month of the started company, "2026-12".
     */
    private static function month(): string
    {
        return LocalTime::now()->format('Y-m');
    }

    private static function connection(): Connection
    {
        return DB::connection((string) config('tenancy.database.central_connection'));
    }

    /**
     * @throws RuntimeException outside of a company
     */
    private static function startedCompany(): string
    {
        $tenant = tenant();

        if (! tenancy()->initialized || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Nenhuma empresa iniciada para medir o uso da IA.');
        }

        return $tenant->id;
    }
}
