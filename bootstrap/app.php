<?php

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Http\Middleware\EnsureIntegrationSecret;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['integration.secret' => EnsureIntegrationSecret::class]);
        $middleware->throttleApi('integrations');
        // Não há rota `login` fora do painel: visitante em rota web autenticada vai para o login do Filament.
        $middleware->redirectGuestsTo(fn (): string => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (ConversationActionNotAllowed $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage()], 409)
            : null);

        $exceptions->render(fn (ModelNotFoundException $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => 'Recurso não encontrado'], 404)
            : null);

        $exceptions->render(fn (NotFoundHttpException $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => 'Recurso não encontrado'], 404)
            : null);
    })->create();
