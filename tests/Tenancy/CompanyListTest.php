<?php

use App\Filament\Platform\Pages\CreateCompany;
use App\Filament\Platform\Resources\Companies\CompanyResource;
use App\Filament\Platform\Resources\Companies\Pages\ListCompanies;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\TenantPolicy;
use App\Support\TenantUrl;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\FakeCreateTenant;

function companiesUrl(): string
{
    return platformUrl('/empresas');
}

/**
 * A company whose creation did not finish: only the central row, no database.
 */
function unreadyCompany(): Tenant
{
    return Tenant::query()->create(['id' => 'pela-metade', 'name' => 'Empresa Pela Metade', 'ready_at' => null]);
}

/**
 * The HTML of the only row of the table with the given text.
 */
function companyRow(string $html, string $text): string
{
    preg_match_all('~<tr\b[^>]*>.*?</tr>~s', $html, $rows);
    $found = array_values(array_filter($rows[0], fn (string $row): bool => str_contains(strip_tags($row), $text)));

    expect($found)->toHaveCount(1);

    return $found[0];
}

/**
 * What a person reads in a piece of HTML, with the spaces collapsed.
 */
function readableText(string $html): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));
}

/*
|--------------------------------------------------------------------------
| What the list shows (RF-31, UI-06)
|--------------------------------------------------------------------------
*/

test('the list shows every company, and says in text which one is ready', function () {
    unreadyCompany();
    signInToPlatform(platformPerson());

    $html = (string) $this->get(companiesUrl())->assertOk()->assertSee('Empresas')->getContent();

    expect(readableText(companyRow($html, $this->a->name)))->toContain($this->a->id)->toContain('pronta')->not->toContain('não pronta')
        ->and(readableText(companyRow($html, $this->b->name)))->toContain($this->b->id)->not->toContain('não pronta')
        ->and(readableText(companyRow($html, 'Empresa Pela Metade')))->toContain('pela-metade')->toContain('não pronta');
});

test('only the ready company has a link, to its own address and in a new tab', function () {
    unreadyCompany();
    signInToPlatform(platformPerson());

    $html = (string) $this->get(companiesUrl())->assertOk()->getContent();

    expect(preg_match_all('~<a\b[^>]*>(.*?)</a>~s', companyRow($html, $this->a->name), $links))->toBe(1)
        ->and($links[0][0])->toContain('href="'.TenantUrl::base($this->a).'"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener"')
        ->and(readableText($links[1][0]))->toBe($this->a->id)
        ->and(companyRow($html, 'Empresa Pela Metade'))->not->toMatch('/<a\b/');
});

test('the creation date is shown in the default timezone', function () {
    unreadyCompany()->forceFill(['created_at' => '2026-12-10 02:30:00'])->save();
    signInToPlatform(platformPerson());

    $html = (string) $this->get(companiesUrl())->assertOk()->getContent();

    expect(readableText(companyRow($html, 'Empresa Pela Metade')))->toContain('09/12/2026 23:30');
});

test('what was typed in the name of a company is shown as text', function () {
    unreadyCompany()->update(['name' => '<b>Negrito</b> Inventado']);
    signInToPlatform(platformPerson());

    $this->get(companiesUrl())->assertOk()
        ->assertSee('<b>Negrito</b> Inventado')
        ->assertDontSee('<b>Negrito</b>', false);
});

/*
|--------------------------------------------------------------------------
| Nothing to change but the cap, on the central database (RF-32, RF-49)
|--------------------------------------------------------------------------
*/

test('the only action of the list is the one that changes the cap of a row', function () {
    signInToPlatform(platformPerson());

    $page = Livewire::test(ListCompanies::class)->assertOk()->assertCanSeeTableRecords([$this->a, $this->b]);
    $table = $page->instance()->getTable();

    expect(array_map(fn (Action $action): string => (string) $action->getLabel(), array_values($table->getRecordActions())))->toBe(['Trocar teto'])
        ->and($table->getToolbarActions())->toBe([])
        ->and($table->getHeaderActions())->toBe([])
        ->and($table->getEmptyStateActions())->toBe([])
        ->and($table->getRecordUrl($this->a))->toBeNull()
        ->and($page->instance()->getCachedHeaderActions())->toBe([])
        ->and($page->html())->not->toContain('fi-ta-selection-cell');
});

test('the only page of the list is the index', function () {
    $routes = array_values(array_filter(
        array_keys(Route::getRoutes()->getRoutesByName()),
        fn (string $name): bool => str_starts_with($name, 'filament.platform.resources.'),
    ));

    expect($routes)->toBe(['filament.platform.resources.empresas.index'])
        ->and(array_keys(CompanyResource::getPages()))->toBe(['index']);
});

test('the list opens the database of no company', function () {
    unreadyCompany();
    signInToPlatform(platformPerson());

    $central = [];
    $outside = [];

    DB::listen(function (QueryExecuted $query) use (&$central, &$outside): void {
        if ($query->connectionName === config('tenancy.database.central_connection')) {
            $central[] = $query->sql;
        } else {
            $outside[] = $query->sql;
        }
    });

    $this->get(companiesUrl())->assertOk()->assertSee($this->a->name);

    expect($outside)->toBe([])
        ->and(implode("\n", $central))->toContain('from "tenants"')
        ->and(tenant())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Who gets here (RF-33)
|--------------------------------------------------------------------------
*/

test('a person of a company does not see the list', function () {
    $user = inTenant($this->a, fn () => User::factory()->create());

    $this->actingAs($user, 'web')->get(companiesUrl())
        ->assertRedirect(platformUrl('/login'))
        ->assertDontSee($this->b->name);
    $this->get(tenantUrl($this->a, '/plataforma/empresas'))->assertNotFound();
});

test('the policy decides who sees the list', function () {
    signInToPlatform(platformPerson());

    app()->bind(TenantPolicy::class, fn (): TenantPolicy => new class extends TenantPolicy
    {
        public function viewAny(Authenticatable $user): bool
        {
            return false;
        }
    });

    $this->get(companiesUrl())->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| The menu, and the way here from the delivery (UI-01, UI-03)
|--------------------------------------------------------------------------
*/

test('the menu has exactly the new company and the list, and the panel starts at the list', function () {
    signInToPlatform(platformPerson());

    $html = (string) $this->get(companiesUrl())->assertOk()->getContent();
    preg_match_all('~<span[^>]*\bfi-sidebar-item-label\b[^>]*>(.*?)</span>~s', $html, $labels);

    expect(array_map(readableText(...), $labels[1]))->toBe(['Nova empresa', 'Empresas'])
        ->and(Filament::getPanel('platform')->getHomeUrl())->toBe(CompanyResource::getUrl(panel: 'platform'));
});

test('the list has nothing of an earlier delivery, and never says tenant or inquilino', function () {
    FakeCreateTenant::bind();
    signInToPlatform(platformPerson());

    Livewire::test(CreateCompany::class)
        ->fillForm(['name' => 'Empresa Inventada', 'subdomain' => 'inventada', 'admin_name' => 'Bia Inventada', 'admin_email' => 'bia@example.com'])
        ->call('create')
        ->assertSee(FakeCreateTenant::PASSWORD)
        ->assertSeeHtml('href="'.CompanyResource::getUrl().'"');

    $response = $this->get(companiesUrl())->assertOk()
        ->assertDontSee(FakeCreateTenant::PASSWORD)
        ->assertDontSee(FakeCreateTenant::SECRET);
    $text = strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~is', '', (string) $response->getContent()));

    expect($text)->not->toMatch('/tenant|inquilino/i')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});
