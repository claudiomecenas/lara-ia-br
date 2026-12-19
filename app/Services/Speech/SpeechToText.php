<?php

namespace App\Services\Speech;

interface SpeechToText
{
    /**
     * Transcribe the whole audio. No recognizable speech throws EmptyTranscriptException;
     * any other failure throws AssistantUnavailableException.
     *
     * @throws EmptyTranscriptException
     * @throws AssistantUnavailableException
     */
    public function transcribe(string $bytes, string $mimeType): string;
}
