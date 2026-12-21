<?php

namespace App\Models;

use App\Enums\WhatsappTemplateCategory;
use Carbon\CarbonImmutable;
use Database\Factories\WhatsappTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A message template approved at Meta, registered here to resume a conversation outside the
 * 24 hour window. Templates belong to the WhatsApp account of each number.
 *
 * @property int $id
 * @property int $whatsapp_number_id
 * @property string $name name of the template at Meta
 * @property string $language
 * @property WhatsappTemplateCategory $category category at Meta; sets the price of the message
 * @property string $body approved text, with {{1}} where the contact name goes and {{2}} where the sender's goes
 * @property bool $uses_contact_name the text has {{1}}: first name of the contact
 * @property bool $uses_attendant_name the text has {{2}}: first name of who sends it
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read WhatsappNumber $number
 */
#[Fillable(['whatsapp_number_id', 'name', 'language', 'category', 'body', 'uses_contact_name', 'uses_attendant_name', 'is_active'])]
class WhatsappTemplate extends Model
{
    /** @use HasFactory<WhatsappTemplateFactory> */
    use HasFactory;

    public const string NAME_PLACEHOLDER = '{{1}}';

    public const string ATTENDANT_PLACEHOLDER = '{{2}}';

    /**
     * Matches a variable of the text other than {{1}} and {{2}}: the only two the register sends.
     */
    public const string UNKNOWN_VARIABLE_PATTERN = '/\{\{\s*(?![12]\s*\}\})[^}]*\}\}/';

    public const string UNKNOWN_NAME = 'cliente';

    public const string UNKNOWN_SENDER = 'Atendimento';

    /** @var array<string, mixed> */
    protected $attributes = [
        'language' => 'pt_BR',
        'category' => 'utility',
        'uses_contact_name' => false,
        'uses_attendant_name' => false,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => WhatsappTemplateCategory::class,
            'uses_contact_name' => 'boolean',
            'uses_attendant_name' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<WhatsappNumber, $this>
     */
    public function number(): BelongsTo
    {
        return $this->belongsTo(WhatsappNumber::class, 'whatsapp_number_id');
    }

    /**
     * The text the contact receives. The sender is who sends the template; without one (a
     * preview outside a conversation) the company name stands in.
     */
    public function renderFor(Contact $contact, ?User $sender = null): string
    {
        $text = $this->body;

        foreach ($this->bodyParametersFor($contact, $sender) as $position => $value) {
            $text = str_replace('{{'.($position + 1).'}}', $value, $text);
        }

        return $text;
    }

    /**
     * Values of the body variables Meta expects, in order: {{1}} the first name of the contact,
     * {{2}} the first name of who sends.
     *
     * @return list<string>
     */
    public function bodyParametersFor(Contact $contact, ?User $sender = null): array
    {
        if (! $this->uses_contact_name) {
            return [];
        }

        $contactName = $contact->hasPlaceholderName() ? '' : self::firstName($contact->name);
        $parameters = [$contactName === '' ? self::UNKNOWN_NAME : $contactName];

        if ($this->uses_attendant_name) {
            $senderName = $sender === null ? '' : self::firstName($sender->name);
            $parameters[] = $senderName === '' ? self::UNKNOWN_SENDER : $senderName;
        }

        return $parameters;
    }

    private static function firstName(string $name): string
    {
        return Str::of($name)->trim()->before(' ')->toString();
    }
}
