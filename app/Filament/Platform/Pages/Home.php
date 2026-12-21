<?php

namespace App\Filament\Platform\Pages;

use Filament\Pages\Page;
use Filament\Panel;

/**
 * The start of the panel of the platform, at its root. Out of the menu.
 */
class Home extends Page
{
    protected static ?string $slug = 'inicio';

    protected static ?string $title = 'Início';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.platform.pages.home';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }
}
