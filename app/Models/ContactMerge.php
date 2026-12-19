<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log of one merge of two contacts; read only. `absorbed` is the snapshot of the contact that was deleted.
 *
 * @property int $id
 * @property int $contact_id the contact that stayed
 * @property array<string, mixed> $absorbed
 * @property string $primary_phone the primary phone chosen for the merged contact
 * @property int|null $user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 */
#[Fillable(['contact_id', 'absorbed', 'primary_phone', 'user_id'])]
class ContactMerge extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'absorbed' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
