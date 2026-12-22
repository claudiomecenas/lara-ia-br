<?php

namespace App\Actions\Platform;

use App\Models\Tenant;
use App\Support\Ai\AiUsageMeter;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Changes how many AI messages a company may use in a month. The marks of the month go back to zero, so the
 * warnings can go out again for the new cap, and the thresholds are looked at right away, inside the company: a cap
 * at or below what it already used stops its AI and hands its conversations off.
 *
 * Everything is written in one central transaction: when a step fails the company keeps the cap it had.
 */
class SetCompanyAiCap
{
    /**
     * The largest value the column holds.
     */
    public const int MAX = 2147483647;

    /**
     * @param  int|null  $cap  null goes back to the default of the platform
     *
     * @throws PlatformActionNotAllowed when the cap or the company is refused; nothing is changed
     */
    public function handle(string $subdomain, ?int $cap): void
    {
        if (tenancy()->initialized) {
            throw new LogicException('The cap of a company is only changed from the central context.');
        }

        if ($cap !== null && ($cap < 0 || $cap > self::MAX)) {
            throw PlatformActionNotAllowed::refused(PlatformActionNotAllowed::FIELD_AI_CAP, 'use um número inteiro de 0 a '.self::MAX.', ou deixe vazio para o padrão.');
        }

        $company = Tenant::query()->ready()->find($subdomain)
            ?? throw PlatformActionNotAllowed::refused(PlatformActionNotAllowed::FIELD_SUBDOMAIN, "\"{$subdomain}\" não é de nenhuma empresa pronta.");

        if ($company->ai_monthly_cap === $cap) {
            return;
        }

        try {
            DB::connection((string) config('tenancy.database.central_connection'))->transaction(function () use ($company, $cap): void {
                $company->ai_monthly_cap = $cap;
                $company->save();

                $company->run(function () use ($company): void {
                    AiUsageMeter::resetWarnings($company->id);
                    AiUsageMeter::evaluateThresholds($company->id);
                });
            });
        } finally {
            $this->backToCentral();
        }
    }

    /**
     * `run()` already goes back by itself, but not when what it runs fails.
     */
    private function backToCentral(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
    }
}
