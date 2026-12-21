<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * One browser going through several hosts with real requests: it keeps the cookies of each host apart, as they
 * leave without the `Domain` attribute, and sends them back as they came. Between two requests nothing stays in
 * memory (person, guard, session), so what a host knows comes only from the cookie and from the session store.
 * Works with the session drivers `array` (one store for every host) and `database` (one table per database).
 */
class HostBrowser
{
    /**
     * @var array<string, array<string, string>> encrypted cookies, by host and name
     */
    private array $cookies = [];

    /**
     * @var TestResponse<Response>|null
     */
    private ?TestResponse $page = null;

    private string $origin = '';

    /**
     * @var array<string, string> the last state of each component of the page
     */
    private array $snapshots = [];

    public function __construct(private readonly TestCase $test) {}

    /**
     * @return TestResponse<Response>
     */
    public function get(string $url): TestResponse
    {
        return $this->page = $this->send('GET', $url);
    }

    /**
     * @return TestResponse<Response>
     */
    public function post(string $url): TestResponse
    {
        return $this->send('POST', $url);
    }

    /**
     * Sends a Livewire update of a component of the last page opened, to the host of the page or to another one.
     * The next update goes on from the state this one answered with.
     *
     * @param  array<string, mixed>  $updates
     * @return TestResponse<Response>
     */
    public function update(string $component, array $updates = [], string $method = '$refresh', ?string $origin = null): TestResponse
    {
        $response = $this->send(
            'POST',
            ($origin ?? $this->origin).route('default-livewire.update', absolute: false),
            (string) json_encode(['components' => [[
                'snapshot' => $this->snapshots[$component] ?? $this->snapshotInPage($component),
                'updates' => (object) $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]]]),
        );

        $snapshot = $response->isOk() ? $response->json('components.0.snapshot') : null;

        if (is_string($snapshot)) {
            $this->snapshots[$component] = $snapshot;
        }

        return $response;
    }

    /**
     * Presents on a host the cookies another host gave, as somebody who copied them would.
     */
    public function copyCookies(string $fromUrl, string $toUrl): void
    {
        $this->cookies[self::host($toUrl)] = $this->cookies[self::host($fromUrl)] ?? [];
    }

    /**
     * @return array<string, string>
     */
    public function cookiesOf(string $url): array
    {
        return $this->cookies[self::host($url)] ?? [];
    }

    /**
     * Forgets what the request before left in memory, as a new PHP process would.
     */
    public static function forgetRequest(): void
    {
        $app = app();

        $app->make('auth')->forgetGuards();
        $app->make('auth')->setDefaultDriver('web');
        $app->make('session')->flush();

        // The `array` driver keeps the sessions in the object itself; the `database` one is tied to the
        // connection of the host it was made on.
        if (config('session.driver') !== 'array') {
            $app->make('session')->forgetDrivers();
        }

        $app->forgetInstance('session.store');
        $app->forgetInstance('auth.driver');

        // Livewire skips the persistent middleware of a page it has just applied it for.
        Livewire::flushState();
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $method, string $url, ?string $json = null): TestResponse
    {
        self::forgetRequest();

        if ($json === null && $method === 'GET') {
            $this->snapshots = [];
            $this->origin = (string) preg_replace('~^(\w+://[^/]+).*$~', '$1', $url);
        }

        $response = $this->test->call($method, $url, [], $this->cookiesOf($url), [], $json === null ? [] : [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_LIVEWIRE' => '1',
        ], $json);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[self::host($url)][$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }

    private function snapshotInPage(string $component): string
    {
        $html = (string) $this->page?->getContent();

        preg_match_all('/<[^>]*wire:snapshot="([^"]+)"[^>]*>/s', $html, $found);

        foreach ($found[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES);

            if ((json_decode($snapshot, true)['memo']['name'] ?? null) === $component) {
                return $snapshot;
            }
        }

        throw new RuntimeException("The component [{$component}] is not in the page.");
    }

    private static function host(string $url): string
    {
        return (string) parse_url($url, PHP_URL_HOST);
    }
}
