<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Http\Middleware\EnsureTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\NullConversationSummarizer;
use App\Services\N8n\HttpN8nClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Services\Speech\FallbackSpeechToText;
use App\Services\Speech\GeminiSpeechToText;
use App\Services\Speech\OpenAiSpeechToText;
use App\Services\Speech\SpeechToText;
use App\Services\Speech\UnavailableSpeechToText;
use App\Services\Whatsapp\TenantWhatsappAccountApi;
use App\Services\Whatsapp\TenantWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\Realtime;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Features\SupportFileUploads\FilePreviewController;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Pending real-time events live per request, job or test, never across them.
        $this->app->scoped(Realtime::class);

        $this->app->singleton(AnthropicClient::class, fn (): AnthropicClient => new AnthropicClient(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: ['timeout' => 20, 'maxRetries' => 0],
        ));

        $this->app->bind(ConversationSummarizer::class, function (Application $app): ConversationSummarizer {
            if ((string) config('services.anthropic.key') === '') {
                return new NullConversationSummarizer;
            }

            return new ClaudeConversationSummarizer($app->make(AnthropicClient::class), (string) config('services.anthropic.summary_model'));
        });

        $this->app->bind(WhatsappCloudApi::class, TenantWhatsappCloudApi::class);
        $this->app->bind(WhatsappAccountApi::class, TenantWhatsappAccountApi::class);

        $this->app->bind(N8nClient::class, function (): N8nClient {
            $url = (string) config('services.n8n.simulation_webhook_url');
            $platformSecret = (string) config('services.n8n.platform_secret');

            if ($url === '' || $platformSecret === '') {
                return new UnconfiguredN8nClient;
            }

            return new HttpN8nClient(
                $url,
                $platformSecret,
                (int) config('services.n8n.simulation_timeout'),
            );
        });

        $this->app->bind(SpeechToText::class, function (): SpeechToText {
            // Gemini first, OpenAI as the fallback (owner's decision, 2026-10-16).
            $providers = [];

            if ((string) config('services.gemini.key') !== '') {
                $providers[] = new GeminiSpeechToText((string) config('services.gemini.key'), (string) config('services.gemini.transcription_model'));
            }

            if ((string) config('services.openai.key') !== '') {
                $providers[] = new OpenAiSpeechToText((string) config('services.openai.key'), (string) config('services.openai.transcription_model'));
            }

            return match (count($providers)) {
                0 => new UnavailableSpeechToText,
                1 => $providers[0],
                default => new FallbackSpeechToText($providers[0], $providers[1]),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Numbers on screen follow the Brazilian format (12.918), whatever APP_LOCALE says.
        Number::useLocale('pt_BR');

        // Counted per company and per IP: the limiter keeps its own cache store, which the company tag does not reach.
        RateLimiter::for('integrations', fn (Request $request): Limit => Limit::perMinute(300)
            ->by('integrations:'.tenant()?->getTenantKey().':'.$request->ip()));

        // The super admin of a company passes every check; everyone else goes through permissions and policies.
        // Whoever is signed in gets here, a person of the platform too: that one is nobody's super admin. The
        // companies themselves are of the platform, so the super admin of one goes through `TenantPolicy` too.
        Gate::before(function (Authenticatable $user, string $ability, array $arguments): ?bool {
            $target = $arguments[0] ?? null;

            if ($target === Tenant::class || $target instanceof Tenant) {
                return null;
            }

            return $user instanceof User && $user->isSuperAdmin() ? true : null;
        });

        $this->guardPackageRoutesByCompany();
        $this->configureDefaults();
    }

    /**
     * Routes registered by the packages with the `web` group, which does not decide the company: the downloads of
     * Filament and the temporary files of Livewire only exist inside one. The Livewire update route stays out on
     * purpose: it serves the central domain too, and the panel of each component refuses the wrong host.
     */
    private function guardPackageRoutesByCompany(): void
    {
        Route::middlewareGroup('filament.actions', [EnsureTenant::class, 'web']);

        // Keeps what is configured for the upload (or the request limit Livewire uses by default). Without
        // repeating the guard: `config:cache` stores the value this method already changed.
        config(['livewire.temporary_file_upload.middleware' => array_values(array_unique([
            EnsureTenant::class,
            ...(array) FileUploadConfiguration::middleware(),
        ]))]);

        FilePreviewController::$middleware = [EnsureTenant::class, 'web'];
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => Password::min(8));
    }
}
