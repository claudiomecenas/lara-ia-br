<?php

namespace Tests\Support;

use App\Services\Speech\AssistantUnavailableException;
use App\Services\Speech\EmptyTranscriptException;
use App\Services\Speech\SpeechToText;

final class FakeSpeechToText implements SpeechToText
{
    /** @var list<array{0: string, 1: string}> */
    public array $received = [];

    private function __construct(private ?string $text, private bool $fails) {}

    public static function returning(string $text): self
    {
        return new self($text, false);
    }

    public static function empty(): self
    {
        return new self(null, false);
    }

    public static function failing(): self
    {
        return new self(null, true);
    }

    public function transcribe(string $bytes, string $mimeType): string
    {
        $this->received[] = [$bytes, $mimeType];

        if ($this->fails) {
            throw new AssistantUnavailableException('fake indisponível');
        }

        return $this->text ?? throw new EmptyTranscriptException('fake vazio');
    }
}
