<?php

namespace App\Services\Speech;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transcription by Gemini's interactions endpoint, with the audio inline in base64.
 */
final class GeminiSpeechToText implements SpeechToText
{
    public const string ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    public const int TIMEOUT_SECONDS = 20;

    public function __construct(private string $apiKey, private string $model) {}

    public function transcribe(string $bytes, string $mimeType): string
    {
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
                ->connectTimeout(5)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(self::ENDPOINT, [
                    'model' => $this->model,
                    'input' => [['type' => 'audio', 'data' => base64_encode($bytes), 'mime_type' => $mimeType]],
                ])
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Transcrição pelo Gemini falhou', ['exception' => $e::class, 'message' => $e->getMessage()]);

            throw new AssistantUnavailableException('Falha na transcrição pelo Gemini', previous: $e);
        }

        return OpenAiSpeechToText::ensureSpeech(self::text((array) $response->json()));
    }

    /**
     * Text blocks of `steps[].content[]`, concatenated; null when the answer has no text block.
     *
     * @param  array<string, mixed>  $json
     */
    private static function text(array $json): ?string
    {
        $text = null;

        foreach ((array) ($json['steps'] ?? []) as $step) {
            foreach ((array) (is_array($step) ? ($step['content'] ?? []) : []) as $block) {
                if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                    $text = ($text ?? '').$block['text'];
                }
            }
        }

        return $text;
    }
}
