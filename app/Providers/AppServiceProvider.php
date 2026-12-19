<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Models\User;
use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\NullConversationSummarizer;
use App\Services\LaraTransfer\HttpLaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\UnconfiguredLaraTransferClient;
use App\Services\N8n\HttpN8nClient;
use App\Services\N8n\N8nClient;
use App\Services\N8n\UnconfiguredN8nClient;
use App\Services\Speech\FallbackSpeechToText;
use App\Services\Speech\GeminiSpeechToText;
use App\Services\Speech\OpenAiSpeechToText;
use App\Services\Speech\SpeechToText;
use App\Services\Speech\UnavailableSpeechToText;
use App\Services\Whatsapp\GraphWhatsappCloudApi;
use App\Services\Whatsapp\UnconfiguredWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\LocalTime;
use App\Support\Realtime;
use Carbon\CarbonImmutable;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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

        $this->app->bind(WhatsappCloudApi::class, function (): WhatsappCloudApi {
            $token = (string) config('services.whatsapp.token');

            if ($token === '') {
                return new UnconfiguredWhatsappCloudApi;
            }

            return new GraphWhatsappCloudApi($token, (string) config('services.whatsapp.graph_version'));
        });

        $this->app->bind(LaraTransferClient::class, function (): LaraTransferClient {
            $url = (string) config('services.laratransfer.url');

            if ($url === '') {
                return new UnconfiguredLaraTransferClient;
            }

            return new HttpLaraTransferClient(
                $url,
                (string) config('services.laratransfer.token'),
                (int) config('services.laratransfer.timeout'),
                (int) config('services.laratransfer.transfers_limit'),
                (int) config('services.laratransfer.sync_timeout'),
            );
        });

        $this->app->bind(N8nClient::class, function (): N8nClient {
            $url = (string) config('services.n8n.simulation_webhook_url');

            if ($url === '') {
                return new UnconfiguredN8nClient;
            }

            return new HttpN8nClient(
                $url,
                (string) config('services.n8n.secret'),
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

        // Dates on screen follow the display timezone (São Paulo); storage stays in UTC.
        FilamentTimezone::set(LocalTime::timezone());

        RateLimiter::for('integrations', fn (Request $request): Limit => Limit::perMinute(300)->by('integrations:'.$request->ip()));

        // The super admin passes every check; everyone else goes through permissions and policies.
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        $this->configureDefaults();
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
