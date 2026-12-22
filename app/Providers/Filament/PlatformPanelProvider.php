<?php

namespace App\Providers\Filament;

use App\Filament\Platform\Auth\Login;
use App\Filament\Platform\Resources\Companies\CompanyResource;
use App\Http\Middleware\BindSessionToTenant;
use App\Http\Middleware\EnsureCentral;
use App\Http\Middleware\PreventResponseCaching;
use App\Http\Middleware\UsePlatformGuard;
use App\Models\PlatformUser;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The panel of the platform, at `/plataforma` on the central domain, for the people of the platform only. It has
 * no sign up, no password recovery and no profile on purpose: access is given and given back by command. Every
 * login asks for the password and the code of the authenticator, set up on the first access.
 */
class PlatformPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id(PlatformUser::PANEL)
            ->path('plataforma')
            ->authGuard(PlatformUser::GUARD)
            ->login(Login::class)
            // Without recovery codes: who loses the authenticator has it erased by command.
            ->multiFactorAuthentication([
                AppAuthentication::make()->brandName((string) config('app.name')),
            ], isRequired: true)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName(fn (): string => (string) config('app.name'))
            ->favicon(fn (): string => asset('favicon.svg'))
            ->colors([
                'primary' => Color::hex('#0070F0'),
            ])
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\Filament\Platform\Resources')
            ->discoverPages(in: app_path('Filament/Platform/Pages'), for: 'App\Filament\Platform\Pages')
            ->homeUrl(fn (): string => CompanyResource::getUrl(panel: PlatformUser::PANEL))
            // The panel only exists on the central domain. Persistent, so the Livewire updates of the panel are
            // guarded too; first, so no session is opened in the database of a company.
            ->middleware([
                EnsureCentral::class,
                UsePlatformGuard::class,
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
                PreventResponseCaching::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
