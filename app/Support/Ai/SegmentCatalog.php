<?php

namespace App\Support\Ai;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;
use Illuminate\Support\Facades\File;

/**
 * The segments a company can choose from: a fixed list, versioned with the code in `resources/ai/segments.php`.
 */
final class SegmentCatalog
{
    /** The generic segment, for the company that fits no other: its name says nothing about the company. */
    public const string OTHER = 'outro-segmento';

    /**
     * Read once per process: the list belongs to the code, never to a company.
     *
     * @var list<Segment>|null
     */
    private static ?array $segments = null;

    /**
     * @return list<Segment>
     */
    public static function all(): array
    {
        if (self::$segments === null) {
            /** @var list<Segment> $segments */
            $segments = require resource_path('ai/segments.php');

            self::$segments = $segments;
        }

        return self::$segments;
    }

    /**
     * The segment of the given identifier, or null when the catalog does not have it.
     */
    public static function find(string $id): ?Segment
    {
        return array_find(self::all(), fn (Segment $segment): bool => $segment->id === $id);
    }

    /**
     * A draft of the catalog: the common text of the drafts filled with what is particular of the segment.
     *
     * @param  string  $demand  completes "Quem escreve costuma querer ..."
     * @param  array{tone: AiTone, address: AiAddress, emoji: AiEmoji, length: AiReplyLength}  $style
     * @param  list<AiFunction>  $functions
     * @param  list<string>  $questions
     * @param  list<string>  $care  what the AI must be careful about in this line of business
     * @param  array<string, string>  $knowledge  content by title
     * @param  list<'saude'|'farmacia'|'advocacia'>  $restrictions
     */
    public static function draft(
        string $id,
        string $name,
        string $demand,
        array $style,
        array $functions,
        array $questions,
        array $care,
        array $knowledge,
        array $restrictions = [],
    ): Segment {
        return new Segment(
            id: $id,
            name: $name,
            prompt: strtr(self::text('_rascunho'), [
                '{{segment.name}}' => $name,
                '{{segment.demand}}' => $demand,
                '{{segment.questions}}' => self::bullets($questions),
                '{{segment.care}}' => self::bullets($care),
            ]),
            suggestedStyle: $style,
            suggestedFunctions: $functions,
            qualifyingQuestions: $questions,
            suggestedKnowledge: self::knowledge($knowledge),
            status: SegmentStatus::Draft,
            restrictions: $restrictions,
        );
    }

    /**
     * A segment the catalog calls tested: its text is written apart, in `resources/ai/segments/<id>.md`.
     *
     * @param  array{tone: AiTone, address: AiAddress, emoji: AiEmoji, length: AiReplyLength}  $style
     * @param  list<AiFunction>  $functions
     * @param  list<string>  $questions
     * @param  array<string, string>  $knowledge  content by title
     */
    public static function tested(
        string $id,
        string $name,
        array $style,
        array $functions,
        array $questions,
        array $knowledge,
    ): Segment {
        return new Segment(
            id: $id,
            name: $name,
            prompt: self::text($id),
            suggestedStyle: $style,
            suggestedFunctions: $functions,
            qualifyingQuestions: $questions,
            suggestedKnowledge: self::knowledge($knowledge),
            status: SegmentStatus::Tested,
        );
    }

    private static function text(string $file): string
    {
        return trim(File::get(resource_path("ai/segments/{$file}.md")));
    }

    /**
     * @param  list<string>  $lines
     */
    private static function bullets(array $lines): string
    {
        return implode("\n", array_map(fn (string $line): string => "- {$line}", $lines));
    }

    /**
     * @param  array<string, string>  $items  content by title
     * @return list<array{title: string, content: string}>
     */
    private static function knowledge(array $items): array
    {
        return array_map(
            fn (string $title, string $content): array => ['title' => $title, 'content' => $content],
            array_keys($items),
            array_values($items),
        );
    }
}
