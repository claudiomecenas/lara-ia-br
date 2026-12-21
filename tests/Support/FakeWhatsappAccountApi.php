<?php

namespace Tests\Support;

use App\Enums\WhatsappAccountFailure;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\MetaTemplate;
use App\Services\Whatsapp\TenantWhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountUnavailable;
use RuntimeException;
use Throwable;

/**
 * The account reads without Meta. What is missing follows the settings of the started company, as in the real
 * client; the reads answer the numbers and templates given, or fail as told. `reads` counts every call to Meta
 * the code under test would have made.
 */
final class FakeWhatsappAccountApi implements WhatsappAccountApi
{
    public int $reads = 0;

    /**
     * @param  list<MetaPhoneNumber>  $numbers
     * @param  list<MetaTemplate>  $templates
     */
    private function __construct(private array $numbers, private array $templates, private ?Throwable $failure) {}

    /**
     * @param  list<MetaPhoneNumber>  $numbers
     * @param  list<MetaTemplate>  $templates
     */
    public static function returning(array $numbers = [], array $templates = []): self
    {
        return new self($numbers, $templates, null);
    }

    public static function failing(WhatsappAccountFailure $reason, ?string $metaMessage = null): self
    {
        return new self([], [], new WhatsappAccountUnavailable($reason, $metaMessage));
    }

    /**
     * A read that breaks with something other than the failure of the contract, as a bug of the client.
     */
    public static function breaking(): self
    {
        return new self([], [], new RuntimeException('Falha inesperada do cliente'));
    }

    public function missing(): array
    {
        return TenantWhatsappAccountApi::missingFields();
    }

    public function phoneNumbers(): array
    {
        $this->read();

        return $this->numbers;
    }

    public function messageTemplates(): array
    {
        $this->read();

        return $this->templates;
    }

    private function read(): void
    {
        $this->reads++;

        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
