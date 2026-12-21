<?php

namespace App\Support;

use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\Tenant;
use App\Models\WhatsappNumberOwner;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The central record of which company owns each WhatsApp number id of Meta.
 *
 * Every call works for the started company (`tenant()`), never for one given by the caller, and refuses
 * outside of a company. A claim inserts straight away, without reading first: when two companies claim the
 * same id at the same time the unique index of the table decides, and the loser gets `TAKEN`. The message
 * never says which company owns the number.
 */
final class WhatsappNumberRegistry
{
    public const string TAKEN = 'Este número do WhatsApp já está cadastrado em outra empresa.';

    /**
     * Records the id as owned by the started company. Claiming again an id the company already owns is
     * accepted and changes nothing.
     *
     * @throws WhatsappActionNotAllowed with `TAKEN` when another company owns the id
     */
    public static function claim(string $phoneNumberId): void
    {
        $tenantId = self::startedTenantId();

        try {
            self::connection()->transaction(function () use ($phoneNumberId, $tenantId): void {
                WhatsappNumberOwner::query()->create(['phone_number_id' => $phoneNumberId, 'tenant_id' => $tenantId]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $owner = WhatsappNumberOwner::query()->where('phone_number_id', $phoneNumberId)->value('tenant_id');

            if ($owner !== $tenantId) {
                throw new WhatsappActionNotAllowed(self::TAKEN, previous: $exception);
            }
        }
    }

    /**
     * Frees the id, but only when the started company owns it: a row of another company is never removed.
     */
    public static function release(string $phoneNumberId): void
    {
        WhatsappNumberOwner::query()
            ->where('phone_number_id', $phoneNumberId)
            ->where('tenant_id', self::startedTenantId())
            ->delete();
    }

    /**
     * Whether another company owns the id: the check of the form, before the claim decides for good.
     */
    public static function isTakenByAnother(string $phoneNumberId): bool
    {
        return WhatsappNumberOwner::query()
            ->where('phone_number_id', $phoneNumberId)
            ->where('tenant_id', '!=', self::startedTenantId())
            ->exists();
    }

    /**
     * The central connection, the one a caller opens its transaction on to write the central row first.
     */
    public static function connection(): Connection
    {
        return DB::connection((string) config('tenancy.database.central_connection'));
    }

    /**
     * @throws RuntimeException outside of a company
     */
    private static function startedTenantId(): string
    {
        $tenant = tenant();

        if (! tenancy()->initialized || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Nenhuma empresa iniciada para registrar o número do WhatsApp.');
        }

        return $tenant->id;
    }
}
