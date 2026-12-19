<?php

namespace App\Support;

use App\Models\ContactEmail;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many email alerts wait for the team (raised by the harvest in a conversation): the number of the email bell.
 * Global, the same for everyone. Contacts in simulation or in the trash never count.
 */
class EmailAlertCounter
{
    public static function count(): int
    {
        return self::query()->count();
    }

    /**
     * @return Builder<ContactEmail>
     */
    public static function query(): Builder
    {
        return ContactEmail::query()
            ->pendingAlert()
            ->whereIn('contact_id', function ($query): void {
                $query->select('id')->from('contacts')
                    ->where('is_simulation', false)
                    ->whereNull('deleted_at');
            });
    }
}
