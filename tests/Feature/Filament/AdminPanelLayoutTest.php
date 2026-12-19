<?php

use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Conversations\ConversationResource;
use App\Livewire\AiClosuresBell;
use App\Livewire\AiReplyFailuresBell;
use App\Livewire\MobileNav;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Vite;

it('lets the sidebar collapse on desktop', function (): void {
    expect(Filament::getPanel('admin')->isSidebarCollapsibleOnDesktop())->toBeTrue();
});

it('uses the full screen width for page content', function (): void {
    expect(Filament::getPanel('admin')->getMaxContentWidth())->toBe(Width::Full);
});

it('gives the Atendimento page and the conversations resource different navigation icons', function (): void {
    expect(ConversationResource::getNavigationIcon())->not->toBe(Atendimento::getNavigationIcon());
});

it('shows Lara Atende as the panel brand name', function (): void {
    expect(Filament::getPanel('admin')->getBrandName())->toBe('Lara Atende');
});

it('uses the Lara Atende logo as the panel brand', function (): void {
    expect((string) Filament::getPanel('admin')->getBrandLogo())->toContain('images/lara-atende-logo.png');
});

it('uses the logo blue as the primary color', function (): void {
    expect(Filament::getPanel('admin')->getColors()['primary'])->toBe(Color::hex('#0070F0'));
});

it('shows the logo on the login page', function (): void {
    $this->get('/admin/login')->assertOk()->assertSee('images/lara-atende-logo.png', false);
});

it('uses the Lara Atende icon as the browser favicon', function (): void {
    expect((string) Filament::getPanel('admin')->getFavicon())->toContain('images/lara-atende-icon.png');

    $this->get('/admin/login')->assertOk()->assertSee('images/lara-atende-icon.png', false);
});

it('mounts the AI closures bell on the panel pages', function (): void {
    loginAsAttendant();

    $this->get(Atendimento::getUrl())->assertSeeLivewire(AiClosuresBell::class);
});

it('mounts the bell of the leads the Bela left waiting on the panel pages', function (): void {
    loginAsAttendant();

    $this->get(Atendimento::getUrl())->assertSeeLivewire(AiReplyFailuresBell::class);
});

it('renders the mobile navigation on panel pages for authenticated users only', function (): void {
    $this->get('/admin/login')->assertOk()->assertDontSee('data-mobile-nav', false);

    loginAsAttendant();

    $this->get(Atendimento::getUrl())->assertOk()->assertSeeLivewire(MobileNav::class);
});

it('loads the voice recorder script in the head of the Chat page', function (): void {
    $hot = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($hot, 'http://vite.test');
    Vite::useHotFile($hot);

    loginAsAttendant();

    $html = $this->get(Chat::getUrl())->assertOk()->getContent();

    $script = strpos((string) $html, 'http://vite.test/resources/js/chat-recorder.js');
    expect($script)->not->toBeFalse()
        ->and($script)->toBeLessThan(strpos((string) $html, '</head>'));

    @unlink($hot);
});

it('loads the emoji picker script in the head of the Chat page', function (): void {
    $hot = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($hot, 'http://vite.test');
    Vite::useHotFile($hot);

    loginAsAttendant();

    $html = $this->get(Chat::getUrl())->assertOk()->getContent();

    $script = strpos((string) $html, 'http://vite.test/resources/js/chat-emoji.js');
    expect($script)->not->toBeFalse()
        ->and($script)->toBeLessThan(strpos((string) $html, '</head>'));

    @unlink($hot);
});

it('loads the PDF preview script in the head of the Chat page', function (): void {
    $hot = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($hot, 'http://vite.test');
    Vite::useHotFile($hot);

    loginAsAttendant();

    $html = $this->get(Chat::getUrl())->assertOk()->getContent();

    $script = strpos((string) $html, 'http://vite.test/resources/js/chat-pdf.js');
    expect($script)->not->toBeFalse()
        ->and($script)->toBeLessThan(strpos((string) $html, '</head>'));

    @unlink($hot);
});

it('opens the panel on Atendimento, at login and by the logo', function (): void {
    loginAsAttendant();

    $this->get('/admin')->assertRedirect(Atendimento::getUrl());

    expect(Filament::getPanel('admin')->getHomeUrl())->toBe(Atendimento::getUrl());
});

it('keeps the widgets page in the menu as Dashboard, after Atendimento and Chat', function (): void {
    loginAsAttendant();

    $this->get(Dashboard::getUrl())->assertOk()->assertSee('Dashboard')->assertDontSee('Painel de Controle');

    expect(Dashboard::getUrl())->toEndWith('/admin/dashboard')
        ->and(Dashboard::getNavigationLabel())->toBe('Dashboard')
        ->and(Dashboard::getNavigationSort())->toBeGreaterThan(Chat::getNavigationSort());
});

it('starts with the sidebar collapsed on desktop, once per browser, and then keeps what the person chooses', function (): void {
    loginAsAttendant();

    $html = (string) $this->get(Atendimento::getUrl())->assertOk()->getContent();

    expect($html)->toContain("localStorage.getItem('lara_sidebar_collapsed_by_default')")
        ->and($html)->toContain("localStorage.setItem('isOpenDesktop', 'false')")
        ->and(strpos($html, 'lara_sidebar_collapsed_by_default'))->toBeLessThan(strpos($html, '</head>'));

    auth()->logout();

    $this->get('/admin/login')->assertOk()->assertDontSee('lara_sidebar_collapsed_by_default', false);
});

it('has no page at the old address of the imported conversations', function (): void {
    loginAsAdministrator();

    $this->get('/admin/legado')->assertNotFound();
});

it('has no Legado item in the side menu', function (): void {
    loginAsAdministrator();

    $labels = collect(Filament::getPanel('admin')->getNavigation())
        ->flatMap(fn ($group) => collect($group->getItems())->map(fn ($item) => $item->getLabel()))
        ->all();

    expect($labels)->not->toBeEmpty()->not->toContain('Legado');
});
