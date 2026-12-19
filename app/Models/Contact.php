<?php

namespace App\Models;

use App\Enums\ContactPersonType;
use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Enums\LaraTransferPhoneIssue;
use App\Enums\MarketingConsent;
use App\Support\BrazilianStates;
use App\Support\ContactEmails;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property bool $is_simulation
 * @property string|null $email
 * @property string|null $uf
 * @property string|null $city
 * @property bool $uf_is_manual the team chose the UF; the phone no longer recalculates it
 * @property ContactPersonType|null $person_type
 * @property CarbonImmutable|null $birthday date only, no time zone
 * @property MarketingConsent $marketing_consent
 * @property CarbonImmutable|null $marketing_consent_at when the consent last changed
 * @property ContactSource $source
 * @property int|null $jetsales_id
 * @property int|null $laratransfer_client_id
 * @property int|null $laratransfer_transfers trips of the client at LaraTransfer; null when not a client
 * @property LaraTransferClientType|null $laratransfer_client_type
 * @property CarbonImmutable|null $laratransfer_synced_at
 * @property CarbonImmutable|null $inbound_cutoff_at messages received before this moment do not count for the 24 h window
 * @property CarbonImmutable|null $laratransfer_phone_pending_at since when the phone here waits to reach LaraTransfer
 * @property LaraTransferPhoneIssue|null $laratransfer_phone_issue why it has not arrived yet
 * @property int|null $laratransfer_phone_conflict_contact_id contact that holds the phone at LaraTransfer
 * @property string|null $wa_id id of the contact at Meta, as it came in the last inbound message
 * @property list<array<string, mixed>>|null $jetsales_data original JetSales rows, one per merged line
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Conversation> $conversations
 * @property-read Collection<int, ContactEmail> $emails
 * @property-read Collection<int, ContactEmail> $activeEmails
 * @property-read Collection<int, ContactPhone> $phones
 * @property-read string $initial
 */
#[Fillable(['name', 'phone', 'is_simulation', 'email', 'source', 'jetsales_id', 'jetsales_data', 'wa_id',
    'city', 'uf', 'uf_is_manual', 'person_type', 'birthday', 'marketing_consent', 'marketing_consent_at',
])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_simulation' => false,
        'source' => 'manual',
        'uf_is_manual' => false,
        'marketing_consent' => 'unknown',
    ];

    protected static function booted(): void
    {
        static::created(function (Contact $contact): void {
            ContactEmails::syncPrimary($contact, true);
        });
        static::updated(function (Contact $contact): void {
            ContactEmails::syncPrimary($contact);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_simulation' => 'boolean',
            'source' => ContactSource::class,
            'jetsales_data' => 'array',
            'uf_is_manual' => 'boolean',
            'person_type' => ContactPersonType::class,
            'birthday' => 'immutable_date',
            'marketing_consent' => MarketingConsent::class,
            'marketing_consent_at' => 'immutable_datetime',
            'laratransfer_client_type' => LaraTransferClientType::class,
            'laratransfer_synced_at' => 'immutable_datetime',
            'inbound_cutoff_at' => 'immutable_datetime',
            'laratransfer_phone_pending_at' => 'immutable_datetime',
            'laratransfer_phone_issue' => LaraTransferPhoneIssue::class,
        ];
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<ContactEmail, $this>
     */
    public function emails(): HasMany
    {
        return $this->hasMany(ContactEmail::class);
    }

    /**
     * @return HasMany<ContactEmail, $this>
     */
    public function activeEmails(): HasMany
    {
        return $this->emails()->active();
    }

    /**
     * The numbers that are not the primary one, newest first.
     *
     * @return HasMany<ContactPhone, $this>
     */
    public function phones(): HasMany
    {
        return $this->hasMany(ContactPhone::class)->latest('created_at')->latest('id');
    }

    public function hasLaraTransferPhonePending(): bool
    {
        return $this->laratransfer_phone_pending_at !== null;
    }

    public function hasActiveEmail(): bool
    {
        return $this->activeEmails()->exists();
    }

    /**
     * Real contacts only, without the synthetic ones of the Bela simulator.
     *
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function real(Builder $query): void
    {
        $query->where('is_simulation', false);
    }

    /**
     * Contacts that are clients at LaraTransfer.
     *
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function client(Builder $query): void
    {
        $query->whereNotNull('laratransfer_client_id');
    }

    /**
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function notClient(Builder $query): void
    {
        $query->whereNull('laratransfer_client_id');
    }

    /**
     * Clients with at least one trip.
     *
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function traveled(Builder $query): void
    {
        $query->where('laratransfer_transfers', '>=', 1);
    }

    /**
     * Recurring clients: two or more trips.
     *
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function recurringClient(Builder $query): void
    {
        $query->where('laratransfer_transfers', '>=', 2);
    }

    /**
     * Clients that never traveled.
     *
     * @param  Builder<Contact>  $query
     */
    #[Scope]
    protected function notTraveled(Builder $query): void
    {
        $query->whereNotNull('laratransfer_client_id')->where('laratransfer_transfers', 0);
    }

    /**
     * The real contact with that phone; synthetic contacts of the simulator never match,
     * so a WhatsApp message never lands in a simulation.
     */
    public static function findByPhone(string $canonical): ?Contact
    {
        return static::query()->real()->where('phone', $canonical)->first();
    }

    /**
     * The real contact with that phone, trash included.
     */
    public static function findByPhoneWithTrashed(string $canonical, bool $lock = false): ?Contact
    {
        $query = static::query()->real()->withoutGlobalScope(SoftDeletingScope::class)->where('phone', $canonical);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    /**
     * The state for display: the UF, "Exterior" for non-Brazilian phones, or a dash when unknown.
     */
    public function ufLabel(): string
    {
        return $this->uf ?? (str_starts_with($this->phone, '+55') ? '—' : 'Exterior');
    }

    /**
     * True when the name is empty or just the phone (raw or formatted), as created from a WhatsApp number.
     */
    /**
     * Where a WhatsApp message to this contact is sent: the id Meta gave when the contact last
     * wrote; for who never wrote here, the number as the JetSales had it (which is what the
     * WhatsApp of that contact answered to), only when it is the primary phone; otherwise the canonical phone digits.
     */
    public function whatsappRecipient(): string
    {
        if ($this->wa_id !== null && $this->wa_id !== '') {
            return $this->wa_id;
        }

        foreach ($this->jetsales_data ?? [] as $row) {
            $number = PhoneNormalizer::digits(is_scalar($row['number'] ?? null) ? (string) $row['number'] : null);

            if ($number !== '' && PhoneNormalizer::key($number) === $this->phone) {
                return $number;
            }
        }

        return PhoneNormalizer::digits($this->phone);
    }

    public function hasPlaceholderName(): bool
    {
        $name = trim($this->name);

        return $name === '' || $name === $this->phone || $name === PhoneNormalizer::format($this->phone);
    }

    /**
     * The phone is always stored canonical (E.164 with `+`, ninth digit applied), whatever
     * the caller typed. A phone that cannot be normalized is refused: it is the key that
     * ties WhatsApp messages to the contact.
     *
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(function (string $value): array {
            $canonical = PhoneNormalizer::key($value)
                ?? throw new InvalidArgumentException("Telefone inválido: {$value}");

            if ($this->attributes['uf_is_manual'] ?? false) {
                return ['phone' => $canonical];
            }

            return ['phone' => $canonical, 'uf' => BrazilianStates::fromPhone($canonical)];
        });
    }

    /**
     * @return Attribute<string, never>
     */
    protected function initial(): Attribute
    {
        return Attribute::get(fn (): string => $this->resolveInitial());
    }

    private function resolveInitial(): string
    {
        $trimmed = trim($this->name);

        return $trimmed === '' ? '?' : mb_strtoupper(mb_substr($trimmed, 0, 1));
    }
}
