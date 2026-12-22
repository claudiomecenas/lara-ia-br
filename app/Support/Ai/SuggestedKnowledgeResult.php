<?php

namespace App\Support\Ai;

/**
 * What became of the items of Conhecimento a segment suggests.
 */
final readonly class SuggestedKnowledgeResult
{
    /**
     * @param  int  $created  items saved now, under test
     * @param  int  $repeated  items skipped because the company already has one with the same title
     * @param  int  $leftOut  items that did not fit in the limit of items in use
     */
    public function __construct(
        public int $created,
        public int $repeated,
        public int $leftOut,
    ) {}
}
