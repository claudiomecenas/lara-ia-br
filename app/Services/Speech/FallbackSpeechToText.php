<?php

namespace App\Services\Speech;

/**
 * Primary provider first; the fallback only when the primary is unavailable. An audio without
 * speech is a result, not a failure, so it does not trigger the fallback.
 */
final class FallbackSpeechToText implements SpeechToText
{
    public function __construct(private SpeechToText $primary, private SpeechToText $fallback) {}

    public function transcribe(string $bytes, string $mimeType): string
    {
        try {
            return $this->primary->transcribe($bytes, $mimeType);
        } catch (AssistantUnavailableException) {
            return $this->fallback->transcribe($bytes, $mimeType);
        }
    }
}
