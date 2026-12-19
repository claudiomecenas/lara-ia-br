<?php

namespace Tests\Support;

use App\Enums\MessageKind;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappMediaUnavailable;
use App\Services\Whatsapp\WhatsappSendFailed;

final class FakeWhatsappCloudApi implements WhatsappCloudApi
{
    /** @var list<array{0: string, 1: int|null}> */
    public array $requested = [];

    /** @var list<array<string, mixed>> messages Meta accepted, in order */
    public array $sent = [];

    /** @var list<array{phone_number_id: string, mime: string, filename: string, size: int}> */
    public array $uploads = [];

    /** Send calls made, failed ones included. */
    public int $attempts = 0;

    private bool $configured = true;

    private ?WhatsappSendFailed $uploadFailure = null;

    private ?WhatsappSendFailed $sendFailure = null;

    /** @var list<WhatsappSendFailed> failures of the next sends, one per send, in order */
    private array $nextSendFailures = [];

    private function __construct(private string $bytes, private string $mime, private ?bool $failsPermanently, private bool $tooBig) {}

    public static function returning(string $bytes, string $mime): self
    {
        return new self($bytes, $mime, null, false);
    }

    public static function failing(bool $permanent): self
    {
        return new self('', '', $permanent, false);
    }

    public static function tooBig(): self
    {
        return new self('', '', null, true);
    }

    /**
     * A configured client whose sends succeed, returning `wamid.fake.N`.
     */
    public static function sending(): self
    {
        return new self('', '', null, false);
    }

    /**
     * Every send fails: transient (worth retrying) or a refusal with Meta's code.
     */
    public function failingSend(bool $transient, ?int $code = null, string $message = 'erro', bool $unconfirmed = false): self
    {
        $this->sendFailure = new WhatsappSendFailed($message, $transient, $code, unconfirmed: $unconfirmed);

        return $this;
    }

    /**
     * Only the next send fails; the ones after it go through. Calls stack in order: the first
     * queued failure hits the next send, the second the send after it, and so on.
     */
    public function failingSendOnce(bool $transient, ?int $code = null, string $message = 'erro', bool $unconfirmed = false): self
    {
        $this->nextSendFailures[] = new WhatsappSendFailed($message, $transient, $code, unconfirmed: $unconfirmed);

        return $this;
    }

    /**
     * Only uploads fail: transient (worth retrying) or a permanent refusal.
     */
    public function failingUpload(bool $transient): self
    {
        $this->uploadFailure = new WhatsappSendFailed('erro no upload', $transient);

        return $this;
    }

    public function unconfigured(): self
    {
        $this->configured = false;

        return $this;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string
    {
        return $this->record(['type' => 'text', 'phone_number_id' => $phoneNumberId, 'to' => $to, 'body' => $body, 'reply_to' => $replyToWamid]);
    }

    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string
    {
        return $this->record(['type' => 'template', 'phone_number_id' => $phoneNumberId, 'to' => $to, 'name' => $name, 'language' => $language, 'parameters' => $bodyParameters, 'reply_to' => null]);
    }

    public function uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string
    {
        if (! $this->configured) {
            throw new WhatsappSendFailed('WhatsApp não configurado', transient: false);
        }

        if ($this->uploadFailure !== null) {
            throw $this->uploadFailure;
        }

        $this->uploads[] = ['phone_number_id' => $phoneNumberId, 'mime' => $mime, 'filename' => $filename, 'size' => strlen($bytes)];

        return 'media.fake.'.count($this->uploads);
    }

    public function sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string
    {
        return $this->record(['type' => $kind->value, 'phone_number_id' => $phoneNumberId, 'to' => $to, 'media_id' => $mediaId, 'caption' => $caption, 'filename' => $filename, 'reply_to' => $replyToWamid]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function record(array $message): string
    {
        if (! $this->configured) {
            throw new WhatsappSendFailed('WhatsApp não configurado', transient: false);
        }

        $this->attempts++;

        $failure = array_shift($this->nextSendFailures);

        if ($failure !== null) {
            throw $failure;
        }

        if ($this->sendFailure !== null) {
            throw $this->sendFailure;
        }

        $this->sent[] = $message;

        return 'wamid.fake.'.count($this->sent);
    }

    public function downloadMedia(string $mediaId, ?int $maxBytes = null): array
    {
        $this->requested[] = [$mediaId, $maxBytes];

        if ($this->tooBig) {
            throw new WhatsappMediaUnavailable(WhatsappMediaUnavailable::TOO_BIG, permanent: true);
        }

        if ($this->failsPermanently !== null) {
            throw new WhatsappMediaUnavailable($this->failsPermanently ? 'Media expired' : 'HTTP 503', $this->failsPermanently);
        }

        return ['bytes' => $this->bytes, 'mime' => $this->mime];
    }
}
