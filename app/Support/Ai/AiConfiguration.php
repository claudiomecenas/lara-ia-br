<?php

namespace App\Support\Ai;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;

/**
 * How the AI of one company is configured. Only carries the values: who saves them checks the limits.
 */
final readonly class AiConfiguration
{
    public const int NAME_MAX = 40;

    public const int COMPANY_TEXT_MAX = 6000;

    public const int BUSINESS_HOURS_MAX = 200;

    public const int SILENCE_HOURS_MIN = 1;

    public const int SILENCE_HOURS_MAX = 720;

    public const int ALERT_MINUTES_MIN = 1;

    public const int ALERT_MINUTES_MAX = 1439;

    /**
     * @param  list<AiFunction>  $functions  the functions turned on
     * @param  int|null  $handoffStageId  where the AI hands the conversation off to; null follows the marked stage
     * @param  string  $businessHours  completes "o atendimento humano funciona ..."
     * @param  int  $silenceHours  silence of the lead until the conversation is closed as "Sem resposta"
     * @param  int  $replyAlertMinutes  how long the lead waits for the AI until the team is warned
     * @param  string  $replyAlertEmails  who gets that warning, separated by commas; empty means only the bell
     */
    public function __construct(
        public bool $enabled = false,
        public string $name = 'IA',
        public ?string $segment = null,
        public AiTone $tone = AiTone::ProfessionalFriendly,
        public AiAddress $address = AiAddress::Informal,
        public AiEmoji $emoji = AiEmoji::Few,
        public AiReplyLength $length = AiReplyLength::Short,
        public array $functions = [],
        public ?int $handoffStageId = null,
        public string $companyText = '',
        public string $businessHours = 'em horário comercial',
        public ?string $googleReviewsUrl = null,
        public int $silenceHours = 24,
        public int $replyAlertMinutes = 5,
        public string $replyAlertEmails = '',
    ) {}

    /**
     * What a company that saved nothing has.
     */
    public static function defaults(): self
    {
        return new self;
    }
}
