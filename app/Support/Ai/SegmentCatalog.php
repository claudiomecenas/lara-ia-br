<?php

namespace App\Support\Ai;

/**
 * The segments a company can choose from: a fixed list, versioned with the code in `resources/ai/segments.php`.
 */
final class SegmentCatalog
{
    /**
     * @return list<Segment>
     */
    public static function all(): array
    {
        /** @var list<Segment> $segments */
        $segments = require resource_path('ai/segments.php');

        return $segments;
    }

    /**
     * The segment of the given identifier, or null when the catalog does not have it.
     */
    public static function find(string $id): ?Segment
    {
        return array_find(self::all(), fn (Segment $segment): bool => $segment->id === $id);
    }
}
