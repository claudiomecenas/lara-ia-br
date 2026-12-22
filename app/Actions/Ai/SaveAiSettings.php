<?php

namespace App\Actions\Ai;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Models\Stage;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\SegmentCatalog;
use App\Support\TenantSettings;
use BackedEnum;

/**
 * Saves how the AI of the started company is configured: all of it, or nothing when one value is invalid. It does
 * not turn the AI on or off. The values that enter the prompt may not carry the titles where the n8n cuts it nor
 * the `{{...}}` placeholders it fills. Who may call it is decided by the policy, in the page.
 */
class SaveAiSettings
{
    /**
     * @throws AiSettingsActionNotAllowed with the field at fault; nothing is written
     */
    public function handle(AiConfiguration $configuration): void
    {
        $configuration = self::tidied($configuration);

        self::checkName($configuration->name);
        self::checkSegment($configuration->segment);
        self::checkFunctions($configuration->functions);
        self::checkHandoffStage($configuration->handoffStageId);
        self::checkCompanyText($configuration->companyText);
        self::checkBusinessHours($configuration->businessHours);
        self::checkGoogleReviewsUrl($configuration->googleReviewsUrl);
        self::checkBetween('silenceHours', $configuration->silenceHours, AiConfiguration::SILENCE_HOURS_MIN, AiConfiguration::SILENCE_HOURS_MAX, 'As horas de silêncio');
        self::checkBetween('replyAlertMinutes', $configuration->replyAlertMinutes, AiConfiguration::ALERT_MINUTES_MIN, AiConfiguration::ALERT_MINUTES_MAX, 'Os minutos até o aviso');
        self::checkEmails($configuration->replyAlertEmails);

        if (TenantSettings::aiConfiguration()->enabled) {
            self::checkStillReady($configuration);
        }

        TenantSettings::setAiConfiguration($configuration);
    }

    /**
     * While the AI is on, a save may not take away what turning it on asks of the configuration: it would go on
     * answering leads with a prompt that misses the segment, the text of the company or every function.
     *
     * @throws AiSettingsActionNotAllowed
     */
    private static function checkStillReady(AiConfiguration $configuration): void
    {
        if ($configuration->segment === null || SegmentCatalog::find($configuration->segment) === null) {
            throw new AiSettingsActionNotAllowed('Com a IA ligada, o segmento não pode ficar vazio. Para tirá-lo, desligue a IA antes.', 'segment');
        }

        if ($configuration->companyText === '') {
            throw new AiSettingsActionNotAllowed('Com a IA ligada, o texto da empresa não pode ficar vazio. Para tirá-lo, desligue a IA antes.', 'companyText');
        }

        if (! array_any($configuration->functions, fn (AiFunction $function): bool => $function->isAvailable())) {
            throw new AiSettingsActionNotAllowed('Com a IA ligada, ao menos uma função (SDR ou venda) fica ligada. Para tirar todas, desligue a IA antes.', 'functions');
        }
    }

    /**
     * The configuration a form describes, by the names of the properties of `AiConfiguration`. Saves nothing and
     * only refuses what does not fit the type of the field (a style out of its list, a broken number); the limits
     * are of `handle()`. A field left out keeps what is stored.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws AiSettingsActionNotAllowed with the field at fault
     */
    public static function configurationFrom(array $values): AiConfiguration
    {
        $stored = TenantSettings::aiConfiguration();
        $has = fn (string $field): bool => array_key_exists($field, $values);
        $text = fn (string $field, string $current): string => $has($field) ? self::text($field, $values[$field]) : $current;
        $optional = fn (string $field, ?string $current): ?string => $has($field) ? (self::text($field, $values[$field]) ?: null) : $current;

        return new AiConfiguration(
            enabled: $stored->enabled,
            name: $text('name', $stored->name),
            segment: $optional('segment', $stored->segment),
            tone: $has('tone') ? self::choice(AiTone::class, 'tone', $values['tone'], 'o tom') : $stored->tone,
            address: $has('address') ? self::choice(AiAddress::class, 'address', $values['address'], 'o tratamento') : $stored->address,
            emoji: $has('emoji') ? self::choice(AiEmoji::class, 'emoji', $values['emoji'], 'o uso de emoji') : $stored->emoji,
            length: $has('length') ? self::choice(AiReplyLength::class, 'length', $values['length'], 'o tamanho das respostas') : $stored->length,
            functions: $has('functions') ? self::functions($values['functions']) : $stored->functions,
            handoffStageId: $has('handoffStageId') ? self::stageId($values['handoffStageId']) : $stored->handoffStageId,
            companyText: $text('companyText', $stored->companyText),
            businessHours: $text('businessHours', $stored->businessHours),
            googleReviewsUrl: $optional('googleReviewsUrl', $stored->googleReviewsUrl),
            silenceHours: $has('silenceHours') ? self::wholeNumber('silenceHours', $values['silenceHours'], 'as horas de silêncio') : $stored->silenceHours,
            replyAlertMinutes: $has('replyAlertMinutes') ? self::wholeNumber('replyAlertMinutes', $values['replyAlertMinutes'], 'os minutos até o aviso') : $stored->replyAlertMinutes,
            replyAlertEmails: $text('replyAlertEmails', $stored->replyAlertEmails),
        );
    }

    /**
     * The same configuration without the spaces around the texts, the repeated functions and the empty emails.
     */
    private static function tidied(AiConfiguration $configuration): AiConfiguration
    {
        $emails = array_filter(array_map(trim(...), explode(',', $configuration->replyAlertEmails)), fn (string $email): bool => $email !== '');

        return new AiConfiguration(...[
            ...get_object_vars($configuration),
            'name' => trim($configuration->name),
            'segment' => $configuration->segment === '' ? null : $configuration->segment,
            'functions' => array_values(array_unique($configuration->functions, SORT_REGULAR)),
            'companyText' => trim($configuration->companyText),
            'businessHours' => trim($configuration->businessHours),
            'googleReviewsUrl' => trim((string) $configuration->googleReviewsUrl) ?: null,
            'replyAlertEmails' => implode(', ', $emails),
        ]);
    }

    private static function checkName(string $name): void
    {
        if ($name === '' || mb_strlen($name) > AiConfiguration::NAME_MAX) {
            self::refuse('name', 'O nome da IA deve ter de 1 a '.AiConfiguration::NAME_MAX.' caracteres.');
        }

        if (str_contains($name, '*')) {
            self::refuse('name', 'O nome da IA não pode ter asterisco (*).');
        }

        self::checkSingleLine('name', $name, 'O nome da IA');
        self::checkPromptText('name', $name, 'O nome da IA');
    }

    private static function checkSegment(?string $segment): void
    {
        if ($segment !== null && SegmentCatalog::find($segment) === null) {
            self::refuse('segment', 'Escolha um segmento da lista.');
        }
    }

    /**
     * @param  list<AiFunction>  $functions
     */
    private static function checkFunctions(array $functions): void
    {
        foreach ($functions as $function) {
            if (! $function->isAvailable()) {
                self::refuse('functions', "A função {$function->label()} ainda não está disponível.");
            }
        }
    }

    private static function checkHandoffStage(?int $stageId): void
    {
        if ($stageId !== null && ! Stage::query()->active()->humanHandled()->whereKey($stageId)->exists()) {
            self::refuse('handoffStageId', 'Escolha uma etapa ativa que não seja atendida pela IA.');
        }
    }

    private static function checkCompanyText(string $text): void
    {
        if (mb_strlen($text) > AiConfiguration::COMPANY_TEXT_MAX) {
            self::refuse('companyText', 'O texto da empresa pode ter no máximo '.AiConfiguration::COMPANY_TEXT_MAX.' caracteres.');
        }

        self::checkPromptText('companyText', $text, 'O texto da empresa');
    }

    private static function checkBusinessHours(string $hours): void
    {
        if (mb_strlen($hours) > AiConfiguration::BUSINESS_HOURS_MAX) {
            self::refuse('businessHours', 'O horário do atendimento humano pode ter no máximo '.AiConfiguration::BUSINESS_HOURS_MAX.' caracteres.');
        }

        self::checkSingleLine('businessHours', $hours, 'O horário do atendimento humano');
        self::checkPromptText('businessHours', $hours, 'O horário do atendimento humano');
    }

    private static function checkGoogleReviewsUrl(?string $url): void
    {
        if ($url === null) {
            return;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            self::refuse('googleReviewsUrl', 'O link de avaliações deve ser um endereço que começa com https://.');
        }

        self::checkPromptText('googleReviewsUrl', $url, 'O link de avaliações');
    }

    private static function checkBetween(string $field, int $value, int $min, int $max, string $label): void
    {
        if ($value < $min || $value > $max) {
            self::refuse($field, "{$label} devem ficar entre {$min} e {$max}.");
        }
    }

    private static function checkEmails(string $emails): void
    {
        if ($emails === '') {
            return;
        }

        foreach (explode(', ', $emails) as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                self::refuse('replyAlertEmails', "O e-mail {$email} não é válido. Separe os e-mails por vírgula.");
            }
        }
    }

    private static function checkSingleLine(string $field, string $value, string $label): void
    {
        if (preg_match('/\R/u', $value) === 1) {
            self::refuse($field, "{$label} não pode ter quebra de linha.");
        }
    }

    /**
     * The n8n cuts the prompt at two titles and fills the placeholders: neither may come from the company.
     */
    private static function checkPromptText(string $field, string $value, string $label): void
    {
        foreach ([PromptBuilder::KNOWLEDGE_TITLE, PromptBuilder::CONVERSATION_TITLE] as $title) {
            $words = array_map(fn (string $word): string => preg_quote($word, '/'), explode(' ', ltrim($title, '# ')));

            if (preg_match('/#\s*'.implode('\s+', $words).'/iu', $value) === 1) {
                self::refuse($field, "{$label} não pode ter o título \"{$title}\", que é reservado.");
            }
        }

        if (preg_match('/\{\{.*?\}\}/su', $value) === 1) {
            self::refuse($field, "{$label} não pode ter marcadores entre chaves duplas, como {{...}}.");
        }
    }

    private static function text(string $field, mixed $value): string
    {
        return $value === null || is_scalar($value) ? trim((string) $value) : self::refuse($field, 'Preencha este campo com texto.');
    }

    /**
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $enum
     * @return TEnum
     */
    private static function choice(string $enum, string $field, mixed $value, string $label): BackedEnum
    {
        if ($value instanceof $enum) {
            return $value;
        }

        return (is_string($value) ? $enum::tryFrom($value) : null) ?? self::refuse($field, "Escolha {$label} na lista.");
    }

    /**
     * @return list<AiFunction>
     */
    private static function functions(mixed $values): array
    {
        if (! is_array($values)) {
            self::refuse('functions', 'Escolha as funções na lista.');
        }

        return array_values(array_map(
            fn (mixed $value): AiFunction => self::choice(AiFunction::class, 'functions', $value, 'as funções'),
            $values,
        ));
    }

    private static function stageId(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : self::wholeNumber('handoffStageId', $value, 'a etapa de destino');
    }

    private static function wholeNumber(string $field, mixed $value, string $label): int
    {
        $number = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return is_int($number) ? $number : self::refuse($field, "Informe {$label} com um número inteiro.");
    }

    /**
     * @throws AiSettingsActionNotAllowed always
     */
    private static function refuse(string $field, string $message): never
    {
        throw new AiSettingsActionNotAllowed($message, $field);
    }
}
