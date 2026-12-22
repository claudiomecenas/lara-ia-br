<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Pages\Atendimento;
use App\Http\Middleware\BindSessionToTenant;
use App\Http\Middleware\EnsureTenant;
use App\Support\Ai\AiSettings;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    private const string COLLAPSED_SIDEBAR_BY_DEFAULT = <<<'HTML'
        <script>
            try {
                if (localStorage.getItem('lara_sidebar_collapsed_by_default') === null) {
                    localStorage.setItem('isOpen', 'false');
                    localStorage.setItem('isOpenDesktop', 'false');
                    localStorage.setItem('lara_sidebar_collapsed_by_default', '1');
                }
            } catch (e) {}
        </script>
        HTML;

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->login(Login::class)
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->brandName(fn (): string => (string) config('app.name'))
            ->favicon(fn (): string => asset('favicon.svg'))
            ->colors([
                'primary' => Color::hex('#0070F0'),
            ])
            ->navigationGroups([
                // The AI group carries the configured name, read when the menu is drawn; the page and the
                // resource in it return the same value. Filament wants every group as an object once one is.
                NavigationGroup::make()->label(fn (): string => AiSettings::name()),
                NavigationGroup::make()->label('Cadastros'),
                NavigationGroup::make()->label('Marketing'),
                NavigationGroup::make()->label('Configurações'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->homeUrl(fn (): string => Atendimento::getUrl())
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->renderHook(
                // The sidebar starts collapsed on desktop. Filament keeps its state in the browser and
                // opens it by default, so the default is written once per browser, before Alpine reads
                // it; from then on it is whatever the person leaves.
                PanelsRenderHook::HEAD_START,
                fn (): string => auth()->check() ? self::COLLAPSED_SIDEBAR_BY_DEFAULT : '',
            )
            ->renderHook(
                // window.laraRecorder for the voice notes of the Chat, window.laraEmoji for the emoji
                // panel of its message field and window.laraPdf for the first page of PDFs (the panel
                // does not load app.js)
                PanelsRenderHook::HEAD_END,
                fn (): string => auth()->check() ? Blade::render("@vite(['resources/js/chat-recorder.js', 'resources/js/chat-emoji.js', 'resources/js/chat-pdf.js'])") : '',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check() ? Blade::render('@livewire(\'realtime-alerts\')@livewire(\'mobile-nav\')') : '',
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => auth()->check() ? Blade::render('@livewire(\'ai-usage-bell\')@livewire(\'email-alerts-bell\')@livewire(\'ai-reply-failures-bell\')@livewire(\'ai-closures-bell\')') : '',
            )
            // The panel only exists inside a company. Persistent, so the Livewire updates of the panel are
            // guarded too; first, so nothing reaches the session without a company.
            ->middleware([
                EnsureTenant::class,
            ], isPersistent: true)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                BindSessionToTenant::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
