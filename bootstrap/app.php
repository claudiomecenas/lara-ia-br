<?php

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Exceptions\Atendimento\StaleAiReply;
use App\Http\Controllers\Webhooks\MetaWhatsappWebhookController;
use App\Http\Middleware\BindSessionToTenant;
use App\Http\Middleware\EnsureCentral;
use App\Http\Middleware\EnsureIntegrationAccess;
use App\Http\Middleware\EnsureIntegrationSecret;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\IdentifyTenantByHost;
use App\Http\Middleware\VerifyMetaSignature;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Fora do grupo `web`: a página do domínio central não abre sessão. Com empresa iniciada segue para o
            // painel no mesmo host; no domínio central mostra a página simples do produto.
            Route::get('/', fn (): RedirectResponse|View => tenancy()->initialized
                ? redirect('/admin')
                : view('central'))->name('home');

            // O webhook da Meta de cada empresa (CT-01, CT-02): público, fora dos grupos `web` e `api` (sem sessão,
            // sem CSRF, sem `X-Integration-Secret` e sem o limitador `integrations`), só no host de uma empresa pronta.
            Route::middleware('tenant')->group(function (): void {
                Route::get('/webhooks/whatsapp', [MetaWhatsappWebhookController::class, 'verify'])->name('webhooks.whatsapp');
                Route::post('/webhooks/whatsapp', [MetaWhatsappWebhookController::class, 'receive'])->middleware('meta.signature');
            });
        },
    )
    // A autorização do tempo real só existe dentro de uma empresa.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['tenant', 'web']])
    ->withMiddleware(function (Middleware $middleware): void {
        // A empresa é decidida pelo host antes de tudo: host desconhecido responde 404 em qualquer caminho.
        $middleware->prepend(IdentifyTenantByHost::class);
        $middleware->alias([
            'central' => EnsureCentral::class,
            'integration.access' => EnsureIntegrationAccess::class,
            'integration.secret' => EnsureIntegrationSecret::class,
            'meta.signature' => VerifyMetaSignature::class,
            'tenant' => EnsureTenant::class,
        ]);
        // O grupo `web` não decide empresa: a rota de atualização do Livewire usa esse grupo e serve também ao
        // domínio central. Cada rota de empresa declara `tenant`, e a lista de prioridade põe o guarda antes dos
        // cookies e da sessão: no domínio central ela responde 404 sem abrir sessão.
        $middleware->prependToPriorityList(EncryptCookies::class, EnsureTenant::class);
        // A sessão é presa à empresa do host logo depois de começar (a lista de prioridade põe o middleware
        // nesse lugar): a sessão de uma empresa apresentada no host de outra perde o login.
        $middleware->web(append: [BindSessionToTenant::class]);
        $middleware->appendToPriorityList(StartSession::class, BindSessionToTenant::class);
        $middleware->api(prepend: [EnsureTenant::class]);
        $middleware->throttleApi('integrations');
        // Não há rota `login` fora do painel: visitante em rota web autenticada vai para o login do Filament,
        // no host da empresa em que a requisição chegou.
        $middleware->redirectGuestsTo(fn (): string => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (ConversationActionNotAllowed $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage()], 409)
            : null);

        // Fim esperado de uma execução do fluxo (o lead escreveu de novo): não é erro para o log.
        $exceptions->dontReport(StaleAiReply::class);
        $exceptions->render(fn (StaleAiReply $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage(), 'reason' => StaleAiReply::REASON], 409)
            : null);

        $exceptions->render(fn (ModelNotFoundException $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => 'Recurso não encontrado'], 404)
            : null);

        $exceptions->render(fn (NotFoundHttpException $e, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => 'Recurso não encontrado'], 404)
            : null);
    })->create();
