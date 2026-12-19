<?php

namespace App\Observers;

use App\Models\Stage;
use App\Support\Realtime;

class StageObserver
{
    public function saved(Stage $stage): void
    {
        Realtime::stagesChanged();
    }

    public function deleted(Stage $stage): void
    {
        Realtime::stagesChanged();
    }
}
