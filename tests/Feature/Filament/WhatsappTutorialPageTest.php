<?php

use App\Enums\UserRole;
use App\Filament\Pages\WhatsappSettings;
use App\Filament\Pages\WhatsappTutorial;
use App\Support\TenantSettings;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

use function Pest\Laravel\get;

/**
 * The eight steps, in the order of the SPEC (RF-53).
 *
 * @return list<string>
 */
function tutorialStepTitles(): array
{
    return [
        'Criar a conta de desenvolvedor',
        'Verificar a empresa',
        'Criar o aplicativo',
        'Gerar o token permanente do usuário de sistema',
        'Registrar o número',
        'Colar o webhook e o código de verificação',
        'Assinar os eventos de mensagens',
        'Criar o modelo de retomada',
    ];
}

it('opens for who configures WhatsApp and sits in the Configurações group', function () {
    loginAsAdministrator();

    get(WhatsappTutorial::getUrl())->assertOk()->assertSee('Tutorial da Meta');

    $group = collect(Filament::getNavigation())->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Configurações');

    expect(WhatsappTutorial::getSlug())->toBe('configuracoes/whatsapp/tutorial')
        ->and(collect($group?->getItems())->map->getLabel()->all())->toBe(['WhatsApp', 'Tutorial da Meta', 'IA', 'Tutorial da IA']);
});

it('refuses the tutorial to who does not configure WhatsApp', function (UserRole $role) {
    loginAs($role);

    get(WhatsappTutorial::getUrl())->assertForbidden();
    expect(WhatsappTutorial::canAccess())->toBeFalse();
})->with([
    'gerente' => [UserRole::Manager],
    'atendente' => [UserRole::Attendant],
]);

it('shows the eight steps in order, each with a text and a place for its picture', function () {
    loginAsAdministrator();

    $html = Livewire::test(WhatsappTutorial::class)
        ->assertSeeInOrder(tutorialStepTitles())
        ->html(stripInitialData: true);

    expect(WhatsappTutorial::steps())->toHaveCount(8)
        ->and(array_column(WhatsappTutorial::steps(), 'title'))->toBe(tutorialStepTitles())
        ->and(substr_count($html, 'data-tutorial-image='))->toBe(8)
        ->and(substr_count($html, 'data-tutorial-step='))->toBe(8);

    foreach (WhatsappTutorial::steps() as $number => $step) {
        expect($step['text'])->not->toBe('')
            ->and($html)->toContain('data-tutorial-image="'.($number + 1).'"');
    }
});

it('shows the webhook address and the verification code of the company in step 6', function () {
    loginAsAdministrator();

    $html = Livewire::test(WhatsappTutorial::class)->html(stripInitialData: true);
    $code = (string) TenantSettings::whatsappVerifyToken();

    preg_match('/data-tutorial-step="6".*?data-tutorial-step="7"/s', $html, $step);

    expect($code)->not->toBe('')
        ->and($step[0] ?? '')->toContain(e(route('webhooks.whatsapp')))
        ->and($step[0] ?? '')->toContain($code);
});

it('links the settings screen and the tutorial both ways', function () {
    loginAsAdministrator();

    Livewire::test(WhatsappTutorial::class)->assertSeeHtml('href="'.e(WhatsappSettings::getUrl()).'"');
    Livewire::test(WhatsappSettings::class)->assertSeeHtml('href="'.e(WhatsappTutorial::getUrl()).'"');
});

it('uses one markup for every screen and never writes the product name by hand', function () {
    $view = (string) file_get_contents(resource_path('views/filament/pages/whatsapp-tutorial.blade.php'));
    $page = (string) file_get_contents(app_path('Filament/Pages/WhatsappTutorial.php'));

    expect($view)->not->toMatch('/\bhidden lg:(block|flex|grid)\b/')
        ->and($view)->not->toMatch('/\blg:hidden\b/')
        ->and($view)->toContain('lg:')
        ->and($view.$page)->not->toContain('Lara')
        ->and(strtolower($view.$page))->not->toContain('ten'.'ant')->not->toContain('inqui'.'lino');
});

it('adds no picture file to the repository', function () {
    $pictures = collect(File::allFiles(public_path()))
        ->merge(File::allFiles(resource_path()))
        ->map(fn (SplFileInfo $file): string => str_replace(base_path().'/', '', $file->getPathname()))
        ->reject(fn (string $path): bool => str_starts_with($path, 'public/build/') || str_starts_with($path, 'public/vendor/') || str_starts_with($path, 'public/fonts/'))
        ->filter(fn (string $path): bool => preg_match('/\.(png|jpe?g|gif|webp|avif|bmp)$/i', $path) === 1)
        ->sort()
        ->values()
        ->all();

    expect($pictures)->toBe(['public/apple-touch-icon.png']);
});
