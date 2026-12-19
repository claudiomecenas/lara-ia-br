<?php

namespace App\Models;

use App\Models\Scopes\NotLegacy;
use App\Models\Scopes\NotSimulated;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Database\Factories\WhatsappNumberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * A WhatsApp number of the company on the Meta Cloud API. The numbers are equivalent doors:
 * the Bela and the whole team answer on all of them.
 *
 * @property int $id
 * @property string $label
 * @property string $phone canonical (E.164)
 * @property string $phone_number_id id of the number at Meta
 * @property bool $is_default
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label', 'phone', 'phone_number_id', 'is_default', 'is_active'])]
class WhatsappNumber extends Model
{
    /** @use HasFactory<WhatsappNumberFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_default' => false,
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        // Exactly one default: marking a number unmarks the others.
        static::saved(function (WhatsappNumber $number): void {
            if ($number->is_default) {
                static::query()->whereKeyNot($number->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The active default number: the one a conversation without a number of its own goes out by.
     */
    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->where('is_active', true)->first();
    }

    public static function findByPhoneNumberId(string $phoneNumberId): ?self
    {
        return static::query()->where('phone_number_id', $phoneNumberId)->first();
    }

    /**
     * Whether something still points at this number (conversations, the legacy included, or
     * templates): it is deactivated instead of deleted.
     */
    public function isInUse(): bool
    {
        return $this->templates()->exists()
            || $this->conversations()->withoutGlobalScopes([NotLegacy::class, NotSimulated::class])->exists();
    }

    public function formattedPhone(): string
    {
        return PhoneNormalizer::format($this->phone) ?? $this->phone;
    }

    /**
     * @return HasMany<WhatsappTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(WhatsappTemplate::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value): string => PhoneNormalizer::key($value)
            ?? throw new InvalidArgumentException("Telefone inválido: {$value}"));
    }
}
