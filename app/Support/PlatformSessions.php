<?php

namespace App\Support;

use App\Models\PlatformUser;
use Illuminate\Support\Facades\DB;

/**
 * The sessions of the central domain, kept in the central `sessions` table.
 */
final class PlatformSessions
{
    /**
     * Ends every session of the person. The connection is always the central one: with a company started, the
     * default connection would reach the sessions of the company, where the same id is somebody else.
     *
     * @return int how many sessions ended
     */
    public static function endFor(PlatformUser $person): int
    {
        return DB::connection((string) config('tenancy.database.central_connection'))
            ->table('sessions')
            ->where('user_id', $person->id)
            ->delete();
    }
}
