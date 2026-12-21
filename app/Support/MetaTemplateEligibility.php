<?php

namespace App\Support;

use App\Enums\WhatsappTemplateCategory;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\MetaTemplate;

/**
 * Whether a message template of Meta can be registered here, under the same rules as the form of the register:
 * a category the register knows; a name, a language and a body within its limits; only the variables {{1}} and
 * {{2}}, in sequence. Since the sending fills in only the variables of the body, a header with media or with a
 * variable, a link button with a variable and a code button make it not registrable too; a fixed text header, a
 * footer and fixed buttons do not.
 */
final class MetaTemplateEligibility
{
    public const string UNKNOWN_CATEGORY = 'A categoria do modelo na Meta não é Utilidade nem Marketing, as únicas que o cadastro aceita.';

    public const string INVALID_NAME = 'O nome do modelo tem algo fora de minúsculas, números e sublinhado, ou passa de 100 caracteres.';

    public const string INVALID_LANGUAGE = 'O idioma do modelo passa de 10 caracteres.';

    public const string INVALID_BODY = 'O modelo não tem texto, ou o texto passa de 1.024 caracteres.';

    public const string MEDIA_HEADER = 'O cabeçalho do modelo tem imagem, vídeo, documento ou localização, que o envio não manda.';

    public const string HEADER_VARIABLE = 'O cabeçalho do modelo tem variável, que o envio não preenche.';

    public const string URL_BUTTON_VARIABLE = 'Um botão de endereço do modelo tem variável, que o envio não preenche.';

    public const string CODE_BUTTON = 'O modelo tem botão de código, que o envio não preenche.';

    public const string UNKNOWN_VARIABLE = 'O texto usa variável fora de {{1}} (nome do contato) e {{2}} (nome de quem atende).';

    public const string ATTENDANT_WITHOUT_CONTACT = 'O texto usa {{2}} sem {{1}}; na Meta as variáveis são em sequência.';

    /** Buttons whose code the sending would have to fill in. */
    private const array CODE_BUTTON_TYPES = ['OTP', 'COPY_CODE'];

    /**
     * Why the template cannot be registered, in Portuguese, or null when it can.
     */
    public static function reason(MetaTemplate $template): ?string
    {
        $body = $template->body();

        return match (true) {
            self::category($template) === null => self::UNKNOWN_CATEGORY,
            preg_match('/^[a-z0-9_]+$/D', $template->name) !== 1 || mb_strlen($template->name) > 100 => self::INVALID_NAME,
            $template->language === '' || mb_strlen($template->language) > 10 => self::INVALID_LANGUAGE,
            $body === null || trim($body) === '' || mb_strlen($body) > 1024 => self::INVALID_BODY,
            default => self::componentsReason($template) ?? self::variablesReason((string) $body),
        };
    }

    /**
     * The fields of the register taken from the template. Only meaningful when `reason()` is null.
     *
     * @return array{name: string, language: string, category: WhatsappTemplateCategory|null, body: string, uses_contact_name: bool, uses_attendant_name: bool}
     */
    public static function data(MetaTemplate $template): array
    {
        $body = (string) $template->body();

        return [
            'name' => $template->name,
            'language' => $template->language,
            'category' => self::category($template),
            'body' => $body,
            'uses_contact_name' => str_contains($body, WhatsappTemplate::NAME_PLACEHOLDER),
            'uses_attendant_name' => str_contains($body, WhatsappTemplate::ATTENDANT_PLACEHOLDER),
        ];
    }

    /**
     * The category of the register for the text Meta gives (`UTILITY`, `MARKETING`), or null when it knows none.
     */
    public static function category(MetaTemplate $template): ?WhatsappTemplateCategory
    {
        return WhatsappTemplateCategory::tryFrom(strtolower($template->category));
    }

    private static function componentsReason(MetaTemplate $template): ?string
    {
        foreach ($template->components as $component) {
            $type = $component['type'] ?? null;

            if ($type === 'HEADER') {
                if (($component['format'] ?? 'TEXT') !== 'TEXT') {
                    return self::MEDIA_HEADER;
                }

                if (self::hasVariable($component['text'] ?? null)) {
                    return self::HEADER_VARIABLE;
                }
            }

            if ($type === 'BUTTONS' && is_array($component['buttons'] ?? null)) {
                foreach ($component['buttons'] as $button) {
                    if (! is_array($button)) {
                        continue;
                    }

                    $buttonType = $button['type'] ?? null;

                    if (in_array($buttonType, self::CODE_BUTTON_TYPES, true)) {
                        return self::CODE_BUTTON;
                    }

                    if ($buttonType === 'URL' && self::hasVariable($button['url'] ?? null)) {
                        return self::URL_BUTTON_VARIABLE;
                    }
                }
            }
        }

        return null;
    }

    private static function variablesReason(string $body): ?string
    {
        if (preg_match(WhatsappTemplate::UNKNOWN_VARIABLE_PATTERN, $body) === 1) {
            return self::UNKNOWN_VARIABLE;
        }

        if (str_contains($body, WhatsappTemplate::ATTENDANT_PLACEHOLDER) && ! str_contains($body, WhatsappTemplate::NAME_PLACEHOLDER)) {
            return self::ATTENDANT_WITHOUT_CONTACT;
        }

        return null;
    }

    private static function hasVariable(mixed $text): bool
    {
        return is_string($text) && str_contains($text, '{{');
    }
}
