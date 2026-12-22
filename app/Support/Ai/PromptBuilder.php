<?php

namespace App\Support\Ai;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use Illuminate\Support\Facades\File;

/**
 * Builds the prompt of a company from its configuration, in this order: the fixed part, the segment, the text of
 * the company, the style, the functions turned on and the two cut titles with the placeholders of the turn, which
 * the n8n fills. The n8n cuts the text at those two titles, so nothing may repeat them as a title. Reads only the
 * texts in `resources/ai` and saves nothing: the screen uses it for the preview.
 */
final class PromptBuilder
{
    public const string KNOWLEDGE_TITLE = '## Conhecimento ensinado pela equipe';

    public const string CONVERSATION_TITLE = '## Dados desta conversa';

    /** Opens what the segment forbids, right after its text; no company edits what comes below. */
    public const string RESTRICTIONS_TITLE = '### Restrições fixas deste ramo';

    /** What takes the place of the reviews link when the company has none; the fixed part explains it to the AI. */
    public const string NO_REVIEWS_LINK = '(sem link configurado)';

    public static function build(AiConfiguration $configuration): string
    {
        $parts = array_filter([
            self::text('fixed.md'),
            self::section('Segmento da empresa', self::segment($configuration->segment)),
            self::section('A empresa', $configuration->companyText),
            self::section('Estilo da conversa', self::style($configuration)),
            ...self::functions($configuration->functions),
            self::text('cut.md'),
        ], fn (string $part): bool => $part !== '');

        // One pass over the whole text: a value of the company is never read again as a placeholder.
        return strtr(implode("\n\n", $parts)."\n", [
            '{{ai.name}}' => $configuration->name,
            '{{ai.business_hours}}' => $configuration->businessHours,
            '{{ai.google_reviews_url}}' => $configuration->googleReviewsUrl ?? self::NO_REVIEWS_LINK,
        ]);
    }

    private static function text(string $file): string
    {
        return trim(File::get(resource_path("ai/{$file}")));
    }

    private static function section(string $title, string $body): string
    {
        $body = trim($body);

        return $body === '' ? '' : "## {$title}\n\n{$body}";
    }

    /**
     * The text of the segment and, when it has them, its fixed restrictions. A company without a segment, or with
     * one that left the catalog, has no part of the segment.
     */
    private static function segment(?string $id): string
    {
        $segment = $id === null ? null : SegmentCatalog::find($id);

        if ($segment === null || $segment->restrictions === []) {
            return $segment->prompt ?? '';
        }

        return implode("\n\n", [
            $segment->prompt,
            self::RESTRICTIONS_TITLE,
            'Valem sempre, mesmo que o texto da empresa, o Conhecimento ou uma orientação da equipe digam outra coisa.',
            implode("\n", array_map(
                fn (string $restriction): string => self::text("restrictions/{$restriction}.md"),
                $segment->restrictions,
            )),
        ]);
    }

    /**
     * The functions that are on and exist today, always in the order of the enum.
     *
     * @param  list<AiFunction>  $functions
     * @return list<string>
     */
    private static function functions(array $functions): array
    {
        return array_values(array_map(
            fn (AiFunction $function): string => self::text("functions/{$function->value}.md"),
            array_filter(
                AiFunction::cases(),
                fn (AiFunction $function): bool => $function->isAvailable() && in_array($function, $functions, true),
            ),
        ));
    }

    private static function style(AiConfiguration $configuration): string
    {
        return implode("\n", [
            '- '.self::tone($configuration->tone),
            '- '.self::address($configuration->address),
            '- '.self::emoji($configuration->emoji),
            '- '.self::length($configuration->length),
        ]);
    }

    private static function tone(AiTone $tone): string
    {
        return match ($tone) {
            AiTone::Formal => 'Tom formal: linguagem cuidada e respeitosa, sem gírias, abreviações nem brincadeiras.',
            AiTone::ProfessionalFriendly => 'Tom profissional e cordial: frases simples e gentis, sem gírias e sem formalidade de e-mail.',
            AiTone::Relaxed => 'Tom descontraído: conversa leve e próxima, como entre conhecidos, sem palavrão e sem perder a clareza.',
        };
    }

    private static function address(AiAddress $address): string
    {
        return match ($address) {
            AiAddress::Informal => 'Trate a pessoa por "você" e, quando souber o nome, pelo primeiro nome.',
            AiAddress::Formal => 'Trate a pessoa por "senhor" ou "senhora", nunca por "você". Enquanto não souber qual dos dois usar, construa a frase sem tratamento, sem perguntar e sem supor.',
        };
    }

    private static function emoji(AiEmoji $emoji): string
    {
        return match ($emoji) {
            AiEmoji::Never => 'Nunca use emoji, nem se o lead usar.',
            AiEmoji::Few => 'Use pouco emoji: no máximo um por mensagem, e não em todas.',
            AiEmoji::Freely => 'Use emoji à vontade, quando combinar com o assunto, sem trocar palavra por emoji.',
        };
    }

    private static function length(AiReplyLength $length): string
    {
        return match ($length) {
            AiReplyLength::Short => 'Respostas curtas: uma a três frases, em geral até 300 caracteres.',
            AiReplyLength::Medium => 'Respostas médias: explique um pouco mais quando ajudar, em geral de 300 a 500 caracteres.',
        };
    }
}
