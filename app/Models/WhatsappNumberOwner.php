<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * The company that owns one WhatsApp number id of Meta: a row of the central database, written only by
 * `App\Support\WhatsappNumberRegistry`. No screen reads it and it never picks the company of a received message
 * (the host does), but the webhook refuses a number it gives to another company.
 *
 * @property int $id
 * @property string $phone_number_id id of the number at Meta
 * @property string $tenant_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['phone_number_id', 'tenant_id'])]
class WhatsappNumberOwner extends Model
{
    use CentralConnection;

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
