<?php

namespace App\Services\Speech;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transcription by OpenAI's audio endpoint. The audio format travels in the file extension.
 */
final class OpenAiSpeechToText implements SpeechToText
{
    public const string ENDPOINT = 'https://api.openai.com/v1/audio/transcriptions';

    public const int TIMEOUT_SECONDS = 20;

    private const string PROMPT = 'Mensagem de voz em português do Brasil de um cliente falando com o atendimento de uma empresa.';

    /** @var array<string, string> */
    private const array EXTENSIONS = [
        'audio/ogg' => 'ogg',
        'audio/opus' => 'ogg',
        'audio/webm' => 'webm',
        'audio/mp4' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/amr' => 'amr',
    ];

    public function __construct(private string $apiKey, private string $model) {}

    public static function filenameFor(string $mimeType): string
    {
        return 'audio.'.(self::EXTENSIONS[$mimeType] ?? 'ogg');
    }

    public function transcribe(string $bytes, string $mimeType): string
    {
        try {
            $response = Http::withToken($this->apiKey)
                ->connectTimeout(5)
                ->timeout(self::TIMEOUT_SECONDS)
                ->attach('file', $bytes, self::filenameFor($mimeType), ['Content-Type' => $mimeType])
                ->post(self::ENDPOINT, ['model' => $this->model, 'prompt' => self::PROMPT, 'response_format' => 'json'])
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Transcrição pela OpenAI falhou', ['exception' => $e::class, 'message' => $e->getMessage()]);

            throw new AssistantUnavailableException('Falha na transcrição pela OpenAI', previous: $e);
        }

        $text = $response->json('text');

        return self::ensureSpeech(is_string($text) ? $text : null);
    }

    /**
     * The provider's text, checked: null (field missing or not a string, an unexpected answer) is
     * a provider failure so the fallback runs; a text without letters or digits is no speech.
     *
     * @throws AssistantUnavailableException
     * @throws EmptyTranscriptException
     */
    public static function ensureSpeech(?string $text): string
    {
        if ($text === null) {
            Log::warning('Transcrição respondeu sem texto no formato esperado');

            throw new AssistantUnavailableException('Resposta de transcrição em formato inesperado');
        }

        $text = trim($text);

        if (preg_match('/[\p{L}\p{N}]/u', $text) !== 1) {
            throw new EmptyTranscriptException('Áudio sem fala reconhecível');
        }

        return $text;
    }
}
