<?php

namespace App\Services\Whatsapp;

use App\Enums\WhatsappAccountFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Reads of the WhatsApp account in Meta's Graph API. Every request is a `GET` with the token of the company as
 * `Bearer`. A list comes in pages of 100, following `paging.next` up to 10 pages and only on Meta's own host,
 * so the token never goes anywhere else. Every failure becomes `WhatsappAccountUnavailable` without the token.
 */
final class GraphWhatsappAccountApi implements WhatsappAccountApi
{
    public const int PAGE_SIZE = 100;

    public const int MAX_PAGES = 10;

    private const string HOST = 'graph.facebook.com';

    /** Meta's error codes, each with the reason it means. */
    private const array CODES = [
        190 => WhatsappAccountFailure::InvalidToken,
        100 => WhatsappAccountFailure::AccountNotFound,
        10 => WhatsappAccountFailure::AccessDenied,
        200 => WhatsappAccountFailure::AccessDenied,
    ];

    public function __construct(
        #[SensitiveParameter] private string $token,
        private string $businessAccountId,
        private string $graphVersion,
    ) {}

    public function missing(): array
    {
        return [];
    }

    public function phoneNumbers(): array
    {
        $numbers = [];

        foreach ($this->items('phone_numbers', 'id,display_phone_number') as $item) {
            $id = $item['id'] ?? null;
            $phone = $item['display_phone_number'] ?? null;

            if (is_string($id) && $id !== '' && is_string($phone) && $phone !== '') {
                $numbers[] = new MetaPhoneNumber($id, $phone);
            }
        }

        return $numbers;
    }

    public function messageTemplates(): array
    {
        $templates = [];

        foreach ($this->items('message_templates', 'name,language,category,status,components') as $item) {
            $name = $item['name'] ?? null;
            $language = $item['language'] ?? null;
            $category = $item['category'] ?? null;
            $status = $item['status'] ?? null;

            if (! is_string($name) || ! is_string($language) || ! is_string($category) || ! is_string($status)) {
                continue;
            }

            $components = is_array($item['components'] ?? null) ? $item['components'] : [];

            $templates[] = new MetaTemplate(
                $name,
                $language,
                $category,
                $status,
                array_values(array_filter($components, 'is_array')),
            );
        }

        return $templates;
    }

    /**
     * Every item of a list of the account, page after page.
     *
     * @return list<array<mixed>>
     */
    private function items(string $edge, string $fields): array
    {
        $items = [];
        $url = sprintf('https://%s/%s/%s/%s', self::HOST, $this->graphVersion, $this->businessAccountId, $edge);
        $query = ['fields' => $fields, 'limit' => self::PAGE_SIZE];

        for ($page = 1; $page <= self::MAX_PAGES && $url !== null; $page++) {
            $response = $this->get($url, $query);
            $data = $response->json('data');

            if (! is_array($data)) {
                throw new WhatsappAccountUnavailable(WhatsappAccountFailure::Other, 'Resposta da Meta em formato inesperado.');
            }

            foreach ($data as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }

            $url = $this->nextPage($response->json('paging.next'));
            $query = null;
        }

        return $items;
    }

    /**
     * The address of the next page, or null when there is none or it points anywhere but Meta's own host.
     */
    private function nextPage(mixed $next): ?string
    {
        if (! is_string($next) || $next === '') {
            return null;
        }

        $parts = parse_url($next);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || strtolower($parts['host'] ?? '') !== self::HOST) {
            return null;
        }

        return $next;
    }

    /**
     * The query goes only on the first page: the address of a next page already carries its own, and an empty
     * query would wipe it.
     *
     * @param  array<string, string|int>|null  $query
     */
    private function get(string $url, ?array $query): Response
    {
        try {
            $response = Http::withToken($this->token)->acceptJson()->connectTimeout(5)->timeout(15)->get($url, $query);
        } catch (ConnectionException) {
            throw new WhatsappAccountUnavailable(WhatsappAccountFailure::Unreachable);
        }

        if ($response->failed()) {
            throw $this->failure($response);
        }

        return $response;
    }

    private function failure(Response $response): WhatsappAccountUnavailable
    {
        $code = $response->json('error.code');
        $message = $response->json('error.message');
        $metaMessage = is_string($message) && trim($message) !== '' ? $this->withoutToken(trim($message)) : null;

        $reason = match (true) {
            is_int($code) && isset(self::CODES[$code]) => self::CODES[$code],
            $response->status() === 401 => WhatsappAccountFailure::InvalidToken,
            $response->status() === 403 => WhatsappAccountFailure::AccessDenied,
            $response->status() === 404 => WhatsappAccountFailure::AccountNotFound,
            $response->serverError() => WhatsappAccountFailure::Unreachable,
            default => WhatsappAccountFailure::Other,
        };

        return new WhatsappAccountUnavailable($reason, $metaMessage);
    }

    /**
     * The text with every occurrence of the token replaced, so that no message carries it.
     */
    private function withoutToken(string $text): string
    {
        return $this->token === '' ? $text : str_replace($this->token, '***', $text);
    }
}
