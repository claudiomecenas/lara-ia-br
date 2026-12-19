<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The widgets page. It lives at /admin/dashboard so that /admin opens on the first item of the
 * menu, Atendimento, which is where the team works.
 */
class Dashboard extends BaseDashboard
{
    protected static string $routePath = 'dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 3;
}
