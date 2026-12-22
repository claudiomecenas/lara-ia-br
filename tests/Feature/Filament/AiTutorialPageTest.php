<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Pages\AiSettings;
use App\Filament\Pages\AiSimulator;
use App\Filament\Pages\AiTutorial;
use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use App\Models\Role;
use App\Support\TenantUrl;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Livewire\Livewire;

use function Pest\Laravel\get;

/**
 * The six steps, in the order of the SPEC (RF-52).
 *
 * @return list<string>
 */
function aiTutorialStepTitles(): array
{
    return [
        'Escolher o segmento',
        'Ajustar o estilo',
        'Escrever o texto da empresa',
        'Cadastrar o Conhecimento',
        'Testar no Simulador',
        'Ligar a IA',
    ];
}

/**
 * The address each step links to, by the number of the step; a step without a link is not there.
 *
 * @return array<int, string>
 */
function aiTutorialLinks(string $html): array
{
    preg_match_all('/<a\b[^>]*data-tutorial-link="\d+"[^>]*>/s', $html, $tags);

    $links = [];

    foreach ($tags[0] as $tag) {
        preg_match('/data-tutorial-link="(\d+)"/', $tag, $number);
        preg_match('/href="([^"]+)"/', $tag, $href);

        $links[(int) ($number[1] ?? 0)] = html_entity_decode($href[1] ?? '');
    }

    return $links;
}

it('opens for who configures the AI and sits in the Configurações group', function () {
    loginAsAdministrator();

    get(AiTutorial::getUrl())->assertOk()->assertSee('Tutorial da IA');

    $group = collect(Filament::getNavigation())->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Configurações');

    expect(AiTutorial::getSlug())->toBe('configuracoes/ia/tutorial')
        ->and(collect($group?->getItems())->map->getLabel()->all())->toContain('Tutorial da IA');
});

it('refuses the tutorial to who does not configure the AI', function (UserRole $role) {
    loginAs($role);

    get(AiTutorial::getUrl())->assertForbidden();
})->with([
    'gerente' => [UserRole::Manager],
    'atendente' => [UserRole::Attendant],
]);

it('shows the six steps in order, each with its text', function () {
    loginAsAdministrator();

    $html = Livewire::test(AiTutorial::class)
        ->assertSeeInOrder(aiTutorialStepTitles())
        ->html(stripInitialData: true);

    expect(array_column(AiTutorial::steps(), 'title'))->toBe(aiTutorialStepTitles())
        ->and(array_column(AiTutorial::steps(), 'text'))->each->not->toBe('')
        ->and(substr_count($html, 'data-tutorial-step='))->toBe(6);
});

it('links each step to the place where it is done', function () {
    loginAsAdministrator();

    $links = aiTutorialLinks(Livewire::test(AiTutorial::class)->html(stripInitialData: true));
    $settings = AiSettings::getUrl();

    expect($links)->toBe([
        1 => "{$settings}#segmento",
        2 => "{$settings}#estilo",
        3 => "{$settings}#texto-da-empresa",
        4 => AiKnowledgeResource::getUrl(),
        5 => AiSimulator::getUrl(),
        6 => "{$settings}#situacao",
    ]);

    $screen = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    foreach (['segmento', 'estilo', 'texto-da-empresa', 'situacao'] as $anchor) {
        expect(substr_count($screen, 'id="'.$anchor.'"'))->toBe(1, $anchor);
    }
});

it('gives no link to a screen the person cannot open', function () {
    loginAsAdministrator();
    Role::findByName(UserRole::Administrator->value)->revokePermissionTo(Permission::TeachAi->value);

    $links = aiTutorialLinks(Livewire::test(AiTutorial::class)->html(stripInitialData: true));

    expect(array_keys($links))->toBe([1, 2, 3, 5, 6]);
});

it('is linked from the screen of the AI', function () {
    loginAsAdministrator();

    Livewire::test(AiSettings::class)->assertSeeHtml('href="'.e(AiTutorial::getUrl()).'"');
});

it('has no real data and writes neither the product, the AI nor a tenant by name', function () {
    loginAsAdministrator();
    useAiConfiguration(['name' => 'Lia Inventada']);

    $source = file_get_contents(resource_path('views/filament/pages/ai-tutorial.blade.php'))
        .file_get_contents(app_path('Filament/Pages/AiTutorial.php'));
    $texts = implode("\n", array_merge(...array_map(array_values(...), AiTutorial::steps())));

    expect($source)->not->toContain((string) config('app.name'))
        ->not->toContain('Lia Inventada')
        ->not->toMatch('#https?://#')
        ->and(strtolower($source))->not->toContain('ten'.'ant')->not->toContain('inqui'.'lino')
        ->and($texts)->not->toMatch('/\S+@\S+/')
        ->not->toMatch('/\d{4,}/')
        ->not->toMatch('/\b[a-z0-9-]+\.(com|net|org|br|io)\b/i');
});

it('uses one markup for every screen and loads nothing from another domain', function () {
    loginAsAdministrator();

    $view = (string) file_get_contents(resource_path('views/filament/pages/ai-tutorial.blade.php'));
    $html = (string) get(AiTutorial::getUrl())->assertOk()->getContent();
    $host = (string) preg_replace('#^https?://#', '', TenantUrl::base());

    preg_match_all('/<(?:script|link)\b[^>]*\b(?:src|href)="(https?:)?\/\/([^\/"]+)/i', $html, $matches);

    expect($matches[2])->each->toBe($host)
        ->and($view)->toContain('lg:')
        ->not->toMatch('/\bhidden lg:(block|flex|grid)\b/')
        ->not->toMatch('/\blg:hidden\b/');
});
