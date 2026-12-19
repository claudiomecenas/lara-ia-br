<?php

namespace App\Services\Ai;

use App\Enums\UserRole;
use App\Mail\AiFallbackAlertMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Registra no log e avisa por e-mail quem tem nível de Administrador ou mais
 * que a IA de Fallback foi acionada. Um e-mail por recurso, provedor e tipo a cada
 * janela; sem destinatário, só o log. Erro no envio é reportado, nunca lançado.
 */
class AiFallbackAlerter
{
    public function report(AiFallbackIncident $incident): void
    {
        Log::error($incident->fallbackFailed ? 'IA de Fallback também falhou' : 'IA de Fallback acionada', $incident->toLogContext());

        $window = max(1, (int) config('services.ai_fallback.alert_every_minutes'));
        $key = "ai-fallback:{$incident->feature}:{$incident->provider}:".($incident->fallbackFailed ? 'parada' : 'fallback');

        if (! Cache::add($key, true, now()->addMinutes($window))) {
            return;
        }

        $recipients = User::query()
            ->whereHas('roles', fn ($query) => $query->where('level', '>=', UserRole::Administrator->level()))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        try {
            Mail::to($recipients)->queue(new AiFallbackAlertMail($incident));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
