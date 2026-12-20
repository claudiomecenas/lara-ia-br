<?php

use App\Filament\Auth\Login;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\TenantDisks;

/**
 * Starts the given company and signs a new Super Admin of it in, as the browser of that company would be:
 * with a session of its own (the cookie is of the host only), not the one left by the company before.
 */
function signInAt(Tenant $tenant): User
{
    auth()->forgetGuards();
    session()->flush();
    tenancy()->initialize($tenant);

    return loginAsSuperAdmin();
}

/**
 * Leaves the test with no company started and nobody signed in: the next request is a visitor's.
 */
function leaveCompanies(): void
{
    auth()->forgetGuards();

    if (tenancy()->initialized) {
        tenancy()->end();
    }
}

/**
 * The absolute URL of a path on a subdomain of the product domain, whether a company lives there or not.
 */
function subdomainUrl(string $subdomain, string $path = '/'): string
{
    return tenantUrl(new Tenant(['id' => $subdomain]), $path);
}

/**
 * The path of the Livewire update route, as the page sends it.
 */
function livewireUpdatePath(): string
{
    return route('default-livewire.update', absolute: false);
}

/**
 * Sends a Livewire update of the board found in the given page: a plain refresh of the component.
 */
function refreshBoardOf(string $html, string $updateUrl): TestResponse
{
    preg_match(
        '/wire:snapshot="([^"]+)"[^>]*wire:name="App\\\\Filament\\\\Pages\\\\Atendimento"|wire:name="App\\\\Filament\\\\Pages\\\\Atendimento"[^>]*wire:snapshot="([^"]+)"/s',
        $html,
        $snapshot,
    );

    $encoded = ($snapshot[1] ?? '') !== '' ? $snapshot[1] : ($snapshot[2] ?? '');

    expect($encoded)->not->toBe('', 'the snapshot of the board was not found in the page');

    return test()->withHeaders(['X-Livewire' => '1'])->postJson($updateUrl, [
        'components' => [[
            'snapshot' => html_entity_decode($encoded, ENT_QUOTES),
            'updates' => (object) [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ]);
}

/**
 * The paths a host that is no ready company must answer 404 on: home, panel, login, API and media. The health
 * route is the one exception: it answers on any host.
 *
 * @return list<string>
 */
function pathsOfEverySurface(): array
{
    return ['/', '/admin', '/admin/login', '/api/integrations/conversations/1', '/media/1'];
}

// The media disk follows the company: a fake folder per company, with the root the configuration gives it.
beforeEach(fn () => TenantDisks::fake(Message::MEDIA_DISK));

/*
|--------------------------------------------------------------------------
| The host of a ready company (RF-09, RF-10)
|--------------------------------------------------------------------------
*/

test('the login page answers on the host of each company, inside that company', function () {
    $this->get(tenantUrl($this->a, '/admin/login'))->assertOk()->assertSeeLivewire(Login::class);

    expect(tenant()?->getTenantKey())->toBe('a')
        ->and(DB::scalar('select current_database()'))->toBe($this->a->database()->getName());

    $this->get(tenantUrl($this->b, '/admin/login'))->assertOk()->assertSeeLivewire(Login::class);

    expect(tenant()?->getTenantKey())->toBe('b')
        ->and(DB::scalar('select current_database()'))->toBe($this->b->database()->getName());
});

test('the login checks the credentials against the people of the company of the host', function () {
    inTenant($this->a, fn () => User::factory()->create(['email' => 'pessoa@example.com', 'password' => 'senha-inventada']));

    $this->get(tenantUrl($this->b, '/admin/login'))->assertOk();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'pessoa@example.com', 'password' => 'senha-inventada'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(request()->getHost())->toBe(TenantUrl::host('b'))
        ->and(auth()->check())->toBeFalse();

    $this->get(tenantUrl($this->a, '/admin/login'))->assertOk();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'pessoa@example.com', 'password' => 'senha-inventada'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(request()->getHost())->toBe(TenantUrl::host('a'))
        ->and(auth()->user()?->email)->toBe('pessoa@example.com');
});

test('the panel shows on the host of each company only what that company has', function () {
    signInAt($this->a);
    Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']);

    signInAt($this->b);
    Stage::factory()->create(['name' => 'ETAPA DA EMPRESA B']);

    signInAt($this->a);

    $this->get(tenantUrl($this->a, '/admin/atendimento'))
        ->assertOk()
        ->assertSee('ETAPA DA EMPRESA A')
        ->assertDontSee('ETAPA DA EMPRESA B');

    signInAt($this->b);

    $this->get(tenantUrl($this->b, '/admin/atendimento'))
        ->assertOk()
        ->assertSee('ETAPA DA EMPRESA B')
        ->assertDontSee('ETAPA DA EMPRESA A');
});

test('media.show reads the message of the company of the host', function () {
    signInAt($this->a);
    $ofA = Message::factory()->audio()->stored('whatsapp/1/voz-da-a.ogg', 'audio/ogg')->create()->id;

    signInAt($this->b);
    $ofB = Message::factory()->audio()->stored('whatsapp/1/voz-da-b.ogg', 'audio/ogg')->create()->id;

    expect($ofA)->toBe($ofB);

    $inB = $this->get(tenantUrl($this->b, "/media/{$ofB}"))->assertRedirect();
    $rootOfB = TenantDisks::root(Message::MEDIA_DISK);

    signInAt($this->a);
    $inA = $this->get(tenantUrl($this->a, "/media/{$ofA}"))->assertRedirect();
    $rootOfA = TenantDisks::root(Message::MEDIA_DISK);

    expect($inA->headers->get('Location'))->toEndWith('/assinado/'.$rootOfA.'/whatsapp/1/voz-da-a.ogg')
        ->and($inB->headers->get('Location'))->toEndWith('/assinado/'.$rootOfB.'/whatsapp/1/voz-da-b.ogg')
        ->and($rootOfA)->not->toBe($rootOfB);
});

test('media.show answers 404 on the host of the company that does not have the message', function () {
    signInAt($this->a);
    $id = Message::factory()->audio()->stored('whatsapp/1/voz-da-a.ogg', 'audio/ogg')->create()->id;

    $this->get(tenantUrl($this->a, "/media/{$id}"))->assertRedirect();

    signInAt($this->b);

    $this->get(tenantUrl($this->b, "/media/{$id}"))->assertNotFound();
});

test('media.preview serves the document of the company of the host', function () {
    signInAt($this->a);
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/contrato-da-a.pdf', '%PDF-1.4 da empresa A');
    $ofA = Message::factory()->document()->stored('whatsapp/1/contrato-da-a.pdf', 'application/pdf')->create()->id;

    signInAt($this->b);
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/contrato-da-b.pdf', '%PDF-1.4 da empresa B');
    $ofB = Message::factory()->document()->stored('whatsapp/1/contrato-da-b.pdf', 'application/pdf')->create()->id;

    expect($ofA)->toBe($ofB)
        ->and($this->get(tenantUrl($this->b, "/media/{$ofB}/preview"))->assertOk()->streamedContent())->toBe('%PDF-1.4 da empresa B');

    signInAt($this->a);

    expect($this->get(tenantUrl($this->a, "/media/{$ofA}/preview"))->assertOk()->streamedContent())->toBe('%PDF-1.4 da empresa A');
});

test('quick-messages.image serves the image of the company of the host', function () {
    signInAt($this->a);
    $ofA = QuickMessage::factory()->withImages(1)->create();
    Storage::disk(Message::MEDIA_DISK)->put($ofA->images[0], 'imagem da empresa A');

    signInAt($this->b);
    $ofB = QuickMessage::factory()->withImages(1)->create();
    Storage::disk(Message::MEDIA_DISK)->put($ofB->images[0], 'imagem da empresa B');

    expect($ofA->id)->toBe($ofB->id)
        ->and($ofA->images[0])->not->toBe($ofB->images[0])
        ->and($this->get(tenantUrl($this->b, "/quick-messages/{$ofB->id}/images/0"))->assertOk()->streamedContent())->toBe('imagem da empresa B');

    signInAt($this->a);

    expect($this->get(tenantUrl($this->a, "/quick-messages/{$ofA->id}/images/0"))->assertOk()->streamedContent())->toBe('imagem da empresa A');
});

test('marketing.export-emails exports the contacts of the company of the host', function () {
    signInAt($this->a);
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create(['name' => 'Ana'])->id, 'email' => 'ana@example.com']);

    signInAt($this->b);
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create(['name' => 'Bia'])->id, 'email' => 'bia@example.com']);

    $inB = $this->get(tenantUrl($this->b, route('marketing.export-emails', absolute: false)))->assertOk()->streamedContent();

    signInAt($this->a);
    $inA = $this->get(tenantUrl($this->a, route('marketing.export-emails', absolute: false)))->assertOk()->streamedContent();

    expect($inA)->toContain('ana@example.com')->not->toContain('bia@example.com')
        ->and($inB)->toContain('bia@example.com')->not->toContain('ana@example.com');
});

test('a Livewire update on the host of a company answers with the data of that company', function () {
    signInAt($this->b);
    Stage::factory()->create(['name' => 'ETAPA DA EMPRESA B']);

    signInAt($this->a);
    Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']);

    $html = (string) $this->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk()->getContent();

    // A stage created after the page was drawn: only the update can bring it.
    Stage::factory()->create(['name' => 'ETAPA NOVA DA EMPRESA A']);

    $response = refreshBoardOf($html, tenantUrl($this->a, livewireUpdatePath()))->assertOk();

    expect(tenant()?->getTenantKey())->toBe('a')
        ->and($response->getContent())
        ->toContain('ETAPA NOVA DA EMPRESA A')
        ->not->toContain('ETAPA DA EMPRESA B');
});

test('home redirects to the panel on the same host of the company', function () {
    $this->get(tenantUrl($this->a, '/'))->assertRedirect(tenantUrl($this->a, '/admin'));
    $this->get(tenantUrl($this->b, '/'))->assertRedirect(tenantUrl($this->b, '/admin'));
});

test('a visitor without a session goes to the login on the host of the company', function () {
    $this->get(tenantUrl($this->a, '/media/1'))->assertRedirect(tenantUrl($this->a, '/admin/login'));
    $this->get(tenantUrl($this->a, '/admin'))->assertRedirect(tenantUrl($this->a, '/admin/login'));
    $this->get(tenantUrl($this->b, '/media/1'))->assertRedirect(tenantUrl($this->b, '/admin/login'));
});

test('the health route answers on the host of a company too', function () {
    $this->get(tenantUrl($this->a, '/up'))->assertOk();
});

/*
|--------------------------------------------------------------------------
| The central domain (RF-11, RF-12, UI-01, UI-03, RF-07)
|--------------------------------------------------------------------------
*/

test('the central domain shows a simple page with the name of the product', function () {
    $response = $this->get(centralUrl('/'))->assertOk()->assertSee(config('app.name'));

    expect(tenant())->toBeNull()
        ->and((string) $response->getContent())
        ->toContain('lang="pt-BR"')
        ->not->toContain('<form')
        ->not->toContain('<a ')
        ->not->toContain('<input')
        ->not->toContain('<button')
        ->not->toContain('/admin')
        ->not->toContain('login')
        ->not->toMatch('/tenant|inquilino/i');
});

test('the name on the central page follows app.name and is not written by hand in the view', function () {
    $source = (string) file_get_contents(resource_path('views/central.blade.php'));

    expect($source)->toContain("config('app.name')")
        ->not->toContain((string) config('app.name'))
        ->not->toContain('<form')
        ->not->toMatch('/tenant|inquilino/i')
        ->toContain('empresa');

    config(['app.name' => 'Produto Inventado']);

    $this->get(centralUrl('/'))->assertOk()->assertSee('Produto Inventado');
});

test('the central page is served without a session and without a company', function () {
    signInAt($this->a);

    $response = $this->get(centralUrl('/'))->assertOk();

    expect(tenant())->toBeNull()
        ->and($response->headers->getCookies())->toBe([]);
});

test('the central domain has no panel and no login', function (string $path) {
    $this->get(centralUrl($path))->assertNotFound();

    expect(tenant())->toBeNull();
})->with(['/admin', '/admin/login', '/admin/atendimento', '/admin/password-reset/request']);

test('the company routes answer 404 on the central domain, without starting a company', function () {
    $queriedCompanyDatabase = false;

    DB::listen(function ($query) use (&$queriedCompanyDatabase): void {
        if ($query->connectionName !== config('tenancy.database.central_connection')) {
            $queriedCompanyDatabase = true;
        }
    });

    $this->get(centralUrl('/media/1'))->assertNotFound();
    $this->get(centralUrl('/media/1/preview'))->assertNotFound();
    $this->get(centralUrl('/quick-messages/1/images/0'))->assertNotFound();
    $this->get(centralUrl(route('marketing.export-emails', absolute: false)))->assertNotFound();

    $this->getJson(centralUrl('/api/integrations/conversations/1'), integrationHeaders())
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso não encontrado']);
    $this->postJson(centralUrl('/api/integrations/whatsapp/inbound'), [], integrationHeaders())->assertNotFound();

    $this->post(centralUrl('/broadcasting/auth'), ['channel_name' => 'private-atendimento', 'socket_id' => '1.1'])->assertNotFound();
    $this->get(centralUrl('/broadcasting/auth'))->assertNotFound();

    $this->postJson(centralUrl(livewireUpdatePath()), ['components' => []])->assertNotFound();

    expect(tenant())->toBeNull()
        ->and($queriedCompanyDatabase)->toBeFalse();
});

test('a Livewire update of a company is refused on the central domain', function () {
    signInAt($this->a);
    Stage::factory()->create(['name' => 'ETAPA DA EMPRESA A']);

    $html = (string) $this->get(tenantUrl($this->a, '/admin/atendimento'))->assertOk()->getContent();

    $response = refreshBoardOf($html, centralUrl(livewireUpdatePath()))->assertNotFound();

    expect($response->getContent())->not->toContain('ETAPA DA EMPRESA A')
        ->and(tenant())->toBeNull();
});

test('the health route keeps answering on the central domain', function () {
    $this->get(centralUrl('/up'))->assertOk();

    expect(tenant())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Any other host (RF-13)
|--------------------------------------------------------------------------
*/

test('a subdomain of no company answers 404 on every path', function (string $path) {
    $this->get(subdomainUrl('inexistente', $path))->assertNotFound();

    expect(tenant())->toBeNull();
})->with(pathsOfEverySurface(...));

test('the subdomain of a company that is not ready answers 404 on every path', function (string $path) {
    $this->get(tenantUrl($this->b, '/admin/login'))->assertOk();

    $this->b->forceFill(['ready_at' => null])->save();

    $this->get(tenantUrl($this->b, $path))->assertNotFound();

    expect(tenant())->toBeNull();

    $this->get(tenantUrl($this->a, '/admin/login'))->assertOk();
})->with(pathsOfEverySurface(...));

test('the API answers 404 with its own body on a host that is no ready company', function () {
    $this->b->forceFill(['ready_at' => null])->save();

    foreach ([subdomainUrl('inexistente', '/api/integrations/conversations/1'), tenantUrl($this->b, '/api/integrations/conversations/1')] as $url) {
        $this->getJson($url, integrationHeaders())
            ->assertNotFound()
            ->assertExactJson(['message' => 'Recurso não encontrado']);
    }
});

test('a host that is not a direct subdomain of the product domain answers 404', function (string $subdomain) {
    $this->get(subdomainUrl($subdomain, '/'))->assertNotFound();
    $this->get(subdomainUrl($subdomain, '/admin/login'))->assertNotFound();

    expect(tenant())->toBeNull();
})->with([
    'a level below a company' => ['x.a'],
    'underscore' => ['a_b'],
]);

test('a host outside of the product domain answers 404 even when it starts like a company', function () {
    $outside = str_replace(TenantUrl::productDomain(), 'fora-'.TenantUrl::productDomain(), tenantUrl($this->a, '/admin/login'));

    $this->get($outside)->assertNotFound();
    $this->get(str_replace('/admin/login', '/', $outside))->assertNotFound();

    expect(tenant())->toBeNull();
});

test('the host is matched without regard to case', function () {
    $this->get(str_replace(TenantUrl::host('a'), strtoupper(TenantUrl::host('a')), tenantUrl($this->a, '/admin/login')))->assertOk();

    expect(tenant()?->getTenantKey())->toBe('a');
});

/*
|--------------------------------------------------------------------------
| The health route answers on any host (RF-63)
|--------------------------------------------------------------------------
*/

test('the health route answers 200 on any host, without looking for a company and without starting one', function (Closure $url) {
    // A company left started by the request before, as in a worker that serves many requests.
    $this->get(tenantUrl($this->b, '/admin/login'))->assertOk();

    $queries = 0;

    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $this->get($url($this))->assertOk();

    expect(tenant())->toBeNull()
        ->and(tenancy()->initialized)->toBeFalse()
        ->and($queries)->toBe(0);
})->with([
    'the central domain' => [fn (): string => centralUrl('/up')],
    'the host of a ready company' => [fn ($test): string => tenantUrl($test->a, '/up')],
    'an unknown subdomain' => [fn (): string => subdomainUrl('inexistente', '/up')],
    'a host that is not of the product' => [fn ($test): string => str_replace(TenantUrl::productDomain(), 'fora-'.TenantUrl::productDomain(), tenantUrl($test->a, '/up'))],
]);

test('no other path of an unknown subdomain gains the exception of the health route', function (string $path) {
    $this->get(subdomainUrl('inexistente', $path))->assertNotFound();

    expect(tenant())->toBeNull();
})->with(['/', '/admin', '/up/outro', '/upx', '/admin/up']);

/*
|--------------------------------------------------------------------------
| The product domain comes from the configuration (RF-08)
|--------------------------------------------------------------------------
*/

test('changing the product domain changes the hosts that answer', function () {
    $oldCompany = tenantUrl($this->a, '/admin/login');
    $oldCentral = centralUrl('/');

    $this->get($oldCompany)->assertOk();
    $this->get($oldCentral)->assertOk();

    config(['tenancy.product_domain' => 'outro-'.config('tenancy.product_domain')]);

    $newCompany = tenantUrl($this->a, '/admin/login');

    expect($newCompany)->not->toBe($oldCompany);

    $this->get($newCompany)->assertOk()->assertSeeLivewire(Login::class);

    expect(tenant()?->getTenantKey())->toBe('a');

    $this->get(tenantUrl($this->a, '/'))->assertRedirect(tenantUrl($this->a, '/admin'));
    $this->get(centralUrl('/'))->assertOk()->assertSee(config('app.name'));
    $this->get(centralUrl('/admin'))->assertNotFound();

    $this->get($oldCompany)->assertNotFound();
    $this->get($oldCentral)->assertNotFound();
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
