<?php

use App\Actions\Platform\CompanyCreationInProgress;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Filament\Platform\Pages\CreateCompany;
use App\Filament\Platform\Resources\Companies\CompanyResource;
use App\Models\User;
use App\Policies\TenantPolicy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FakeCreateTenant;

const TYPED_COMPANY = [
    'name' => 'Empresa Inventada',
    'subdomain' => 'inventada',
    'admin_name' => 'Bia Inventada',
    'admin_email' => 'bia@example.com',
];

function newCompanyUrl(): string
{
    return platformUrl('/nova-empresa');
}

/**
 * Signs a person of the platform in, fills the form of the page and sends it.
 */
function submitCompany(): Testable
{
    signInToPlatform(platformPerson());

    return Livewire::test(CreateCompany::class)->fillForm(TYPED_COMPANY)->call('create');
}

/**
 * Nothing of a delivery is on the screen, and what was typed still is.
 */
function expectNoDelivery(Testable $page): void
{
    $page->assertDontSeeHtml('data-delivery')
        ->assertDontSee(FakeCreateTenant::PASSWORD)
        ->assertDontSee(FakeCreateTenant::SECRET)
        ->assertSchemaStateSet(TYPED_COMPANY);
}

/*
|--------------------------------------------------------------------------
| The delivery, once (RF-21, RF-22, UI-03)
|--------------------------------------------------------------------------
*/

test('the answer of the creation shows the four values, each with a copy button that stays in the browser', function () {
    $fake = FakeCreateTenant::bind();

    $page = submitCompany()->assertHasNoErrors()->assertNoRedirect()->assertNotNotified();
    $html = $page->html();

    expect($fake->calls)->toBe([[
        'name' => 'Empresa Inventada',
        'subdomain' => 'inventada',
        'adminName' => 'Bia Inventada',
        'adminEmail' => 'bia@example.com',
    ]]);

    preg_match_all('/<input\b[^>]*data-delivery-value[^>]*>/s', $html, $fields);
    // The script of the button has ">" in it: the tag ends right after the marker.
    preg_match_all('/<button\b(?:(?!<button\b).)*?data-delivery-copy\s*>/s', $html, $buttons);

    expect($fields[0])->toHaveCount(4)->each->toContain('readonly')
        ->and($buttons[0])->toHaveCount(4)->each->toContain('navigator.clipboard.writeText')
        ->and(implode('', $buttons[0]))->not->toContain('wire:click');

    foreach (['https://endereco-da-entrega.example.com', 'bia@example.com', FakeCreateTenant::PASSWORD, FakeCreateTenant::SECRET] as $position => $value) {
        expect($fields[0][$position])->toContain('value="'.$value.'"');
    }

    $page->assertSee('A senha e o segredo da API não serão mostrados de novo.')
        ->assertSee('Ir para a lista de empresas')
        ->assertSeeHtml('href="'.CompanyResource::getUrl().'"')
        // The form steps aside, so a second click does not throw the delivery away.
        ->assertDontSeeHtml('wire:submit="create"')
        ->assertSet('data', array_fill_keys(array_keys(TYPED_COMPANY), null));
});

test('the password and the secret are in no later answer and never in the state of the page', function () {
    FakeCreateTenant::bind();

    $page = submitCompany()->assertSee(FakeCreateTenant::PASSWORD)->assertSee(FakeCreateTenant::SECRET);

    expect(json_encode($page->snapshot))
        ->not->toContain(FakeCreateTenant::PASSWORD)
        ->not->toContain(FakeCreateTenant::SECRET);

    $page->call('$refresh')
        ->assertDontSee(FakeCreateTenant::PASSWORD)
        ->assertDontSee(FakeCreateTenant::SECRET)
        ->assertDontSeeHtml('data-delivery')
        ->assertSeeHtml('wire:submit="create"');

    foreach ([newCompanyUrl(), platformUrl()] as $url) {
        $response = $this->get($url)->assertOk()
            ->assertDontSee(FakeCreateTenant::PASSWORD)
            ->assertDontSee(FakeCreateTenant::SECRET)
            ->assertDontSee('Empresa Inventada')
            ->assertDontSee('bia@example.com');

        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

/*
|--------------------------------------------------------------------------
| Refusals and failures (RF-24, RF-25, RF-26a)
|--------------------------------------------------------------------------
*/

test('a refused value is said on its own field, and what was typed stays', function (TenantCreationFailed $refusal, string $field) {
    FakeCreateTenant::bind(fn () => throw $refusal);

    $page = submitCompany()->assertSee($refusal->getMessage());

    expect($page->errors()->toArray())->toBe(["data.{$field}" => [$refusal->getMessage()]]);
    $page->assertDontSeeHtml('data-creation-failure');
    expectNoDelivery($page);
})->with([
    'company name' => fn (): array => [TenantCreationFailed::refused(CreateTenant::FIELD_NAME, 'motivo inventado.'), 'name'],
    'subdomain' => fn (): array => [TenantCreationFailed::refused(CreateTenant::FIELD_SUBDOMAIN, 'motivo inventado.'), 'subdomain'],
    'person name' => fn (): array => [TenantCreationFailed::refused(CreateTenant::FIELD_ADMIN_NAME, 'motivo inventado.'), 'admin_name'],
    'person e-mail' => fn (): array => [TenantCreationFailed::refused(CreateTenant::FIELD_ADMIN_EMAIL, 'motivo inventado.'), 'admin_email'],
    'database with no company' => fn (): array => [TenantCreationFailed::existingDatabase('teste_empresa_inventada'), 'subdomain'],
]);

test('an empty form is refused by the creation itself, on the field of the company name', function () {
    signInToPlatform(platformPerson());

    Livewire::test(CreateCompany::class)->call('create')->assertHasErrors(['data.name'])->assertSee('informe um nome');
});

test('a creation of the same subdomain still running is said on the subdomain', function () {
    $fake = FakeCreateTenant::bind();
    Cache::lock('platform:create-company:inventada', 60)->get();

    $page = submitCompany();

    expect($page->errors()->toArray())->toBe(['data.subdomain' => [CompanyCreationInProgress::MESSAGE]])
        ->and($fake->calls)->toBe([]);
    expectNoDelivery($page);
});

test('a step that fails is named, with the final state and what to do', function (string $step, string $state) {
    FakeCreateTenant::bind(fn () => throw TenantCreationFailed::atStep($step, $state, new RuntimeException('causa técnica inventada')));

    $page = submitCompany()
        ->assertHasNoErrors()
        ->assertSeeHtml('data-creation-failure')
        ->assertSee($step)
        ->assertSee($state)
        ->assertSee('O motivo técnico está no log da aplicação.')
        ->assertSee(CreateCompany::START_OVER)
        ->assertDontSee('causa técnica inventada');

    expectNoDelivery($page);
})->with([
    CreateTenant::STEP_DATABASE,
    CreateTenant::STEP_MIGRATIONS,
    CreateTenant::STEP_CONTENT,
    CreateTenant::STEP_SETTINGS,
    CreateTenant::STEP_FIRST_USER,
])->with([TenantCreationFailed::STATE_UNDONE, TenantCreationFailed::STATE_NOT_READY]);

test('the error of one attempt is gone in the next one', function () {
    $refuse = true;
    FakeCreateTenant::bind(function () use (&$refuse): void {
        if ($refuse) {
            throw TenantCreationFailed::refused(CreateTenant::FIELD_SUBDOMAIN, 'motivo inventado.');
        }
    });

    $page = submitCompany()->assertHasErrors(['data.subdomain']);
    $refuse = false;

    $page->call('create')->assertHasNoErrors()->assertSee(FakeCreateTenant::PASSWORD);
});

/*
|--------------------------------------------------------------------------
| The form (RF-21, RF-25, RF-26, UI-01, UI-04)
|--------------------------------------------------------------------------
*/

test('the page has the four fields, the warning, and a button that turns off while the creation runs', function () {
    signInToPlatform(platformPerson());

    $response = $this->get(newCompanyUrl())->assertOk()
        ->assertSee('Nova empresa')
        ->assertSee('Nome da empresa')
        ->assertSee('Subdomínio')
        ->assertSee('Nome da primeira pessoa')
        ->assertSee('E-mail da primeira pessoa')
        ->assertSee(CreateCompany::START_OVER)
        ->assertDontSee('data-delivery', false);

    $html = (string) $response->getContent();

    expect(preg_match('/<button\b[^>]*data-create-company[^>]*>/s', $html, $button))->toBe(1)
        ->and($button[0])->toContain('type="submit"')
        ->toContain('wire:loading.attr="disabled"')
        ->toContain('wire:target="create"')
        ->and($html)->toContain('Criando a empresa')
        ->and(CreateCompany::shouldRegisterNavigation())->toBeTrue()
        ->and(CreateCompany::getNavigationLabel())->toBe('Nova empresa');
});

test('no text of the page says tenant or inquilino', function () {
    FakeCreateTenant::bind();

    $pages = [submitCompany()->html(), (string) $this->get(newCompanyUrl())->getContent()];

    foreach ($pages as $html) {
        $text = strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~is', '', $html));

        expect($text)->toContain('empresa')->not->toMatch('/tenant|inquilino/i');
    }
});

/*
|--------------------------------------------------------------------------
| Who gets here, and what the page does not decide (RF-30, RF-33, RNF-08)
|--------------------------------------------------------------------------
*/

test('without a session the page takes to the login', function () {
    $this->get(newCompanyUrl())->assertRedirect(platformUrl('/login'));
});

test('a person of a company does not see the form', function () {
    $user = inTenant($this->a, fn () => User::factory()->create());

    $this->actingAs($user, 'web')->get(newCompanyUrl())
        ->assertRedirect(platformUrl('/login'))
        ->assertDontSee('Nome da empresa');
    $this->get(tenantUrl($this->a, '/plataforma/nova-empresa'))->assertNotFound();
});

test('a person of the platform without the authenticator does not see the form', function () {
    signInToPlatform(platformPerson(withTwoFactor: false));

    $response = $this->get(newCompanyUrl())->assertRedirect()->assertDontSee('Nome da empresa');

    expect((string) $response->headers->get('Location'))->toContain('multi-factor-authentication');
});

test('the policy decides who opens the page and who sends the form', function () {
    $fake = FakeCreateTenant::bind();
    signInToPlatform(platformPerson());

    $page = Livewire::test(CreateCompany::class)->fillForm(TYPED_COMPANY);

    app()->bind(TenantPolicy::class, fn (): TenantPolicy => new class extends TenantPolicy
    {
        public function create(Authenticatable $user): bool
        {
            return false;
        }
    });

    $page->call('create')->assertForbidden();
    expect($fake->calls)->toBe([]);

    $this->get(newCompanyUrl())->assertForbidden();
});

test('the panel of the platform repeats no rule of the creation', function () {
    $sources = collect(File::allFiles(app_path('Filament/Platform')))->map(fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()));

    expect($sources)->not->toBeEmpty();

    foreach ($sources as $source) {
        expect($source)->not->toContain('a-z0-9')
            ->not->toContain('reserved_subdomains')
            ->not->toContain('Subdomain::')
            ->not->toContain('createDatabase');
    }
});
