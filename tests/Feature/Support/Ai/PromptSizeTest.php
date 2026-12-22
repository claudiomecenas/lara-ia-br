<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\SegmentCatalog;

/** The size of `docs/ia/prompt.md` before this feature, in characters, as `ENTREGA.md` registers it. */
const PROMPT_SIZE_BEFORE = 38576;

/**
 * The longest prompt the segment can give: every text of the company at its limit, every function that exists on
 * and the longest combination of style.
 */
function longestPromptSizeOf(string $segment): int
{
    $size = fn (AiTone $tone, AiAddress $address, AiEmoji $emoji, AiReplyLength $length): int => mb_strlen(PromptBuilder::build(new AiConfiguration(
        name: str_repeat('ã', AiConfiguration::NAME_MAX),
        segment: $segment,
        tone: $tone,
        address: $address,
        emoji: $emoji,
        length: $length,
        functions: AiFunction::cases(),
        companyText: str_repeat('ã', AiConfiguration::COMPANY_TEXT_MAX),
        businessHours: str_repeat('ã', AiConfiguration::BUSINESS_HOURS_MAX),
    )));

    $longest = 0;

    foreach (AiTone::cases() as $tone) {
        foreach (AiAddress::cases() as $address) {
            foreach (AiEmoji::cases() as $emoji) {
                foreach (AiReplyLength::cases() as $length) {
                    $longest = max($longest, $size($tone, $address, $emoji, $length));
                }
            }
        }
    }

    return $longest;
}

it('keeps the longest prompt of the catalog within the size of the old one plus the text of the company', function () {
    $sizes = [];

    foreach (SegmentCatalog::all() as $segment) {
        $sizes[$segment->id] = longestPromptSizeOf($segment->id);
    }

    arsort($sizes);

    expect($sizes)->toHaveCount(41)
        ->and(AiConfiguration::COMPANY_TEXT_MAX)->toBe(6000)
        ->and(max($sizes))->toBeGreaterThan(AiConfiguration::COMPANY_TEXT_MAX)
        ->toBeLessThanOrEqual(
            PROMPT_SIZE_BEFORE + AiConfiguration::COMPANY_TEXT_MAX,
            'The longest prompt is the one of ['.array_key_first($sizes).'], with '.max($sizes).' characters.',
        );
});
