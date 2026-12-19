<?php

namespace App\Models;

use App\Enums\ContactPhoneKind;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Database\Factories\ContactPhoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * A phone of a contact that is not the primary one (`contacts.phone`): an old number or another
 * number of the same person. It may be the primary phone of another contact (the alert case),
 * never of its own contact.
 *
 * @property int $id
 * @property int $contact_id
 * @property string $phone always canonical
 * @property ContactPhoneKind $kind
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 */
#[Fillable(['contact_id', 'phone', 'kind', 'created_by_user_id'])]
class ContactPhone extends Model
{
    /** @use HasFactory<ContactPhoneFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ContactPhoneKind::class,
        ];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * The row of another real contact, out of the trash, that registered this canonical phone.
     */
    public static function ownerOf(string $canonical, ?int $exceptContactId = null): ?ContactPhone
    {
        return static::query()
            ->where('phone', $canonical)
            ->when($exceptContactId !== null, fn ($query) => $query->where('contact_id', '!=', $exceptContactId))
            ->whereHas('contact', fn ($query) => $query->real())
            ->with('contact')
            ->first();
    }

    /**
     * Stored canonical, whatever the caller typed; a phone that does not normalize is refused.
     *
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value): string => PhoneNormalizer::key($value)
            ?? throw new InvalidArgumentException("Telefone inválido: {$value}"));
    }
}
