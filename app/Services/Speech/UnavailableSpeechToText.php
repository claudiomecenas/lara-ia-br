<?php

namespace App\Services\Speech;

/**
 * Bound while no transcription key is configured: the media job marks the audio as not
 * transcribed instead of breaking.
 */
final class UnavailableSpeechToText implements SpeechToText
{
    public function transcribe(string $bytes, string $mimeType): string
    {
        throw new AssistantUnavailableException('Transcrição não configurada (OPENAI_API_KEY ou GEMINI_API_KEY)');
    }
}
