<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Models\User;
use App\Support\LiturgicalCalendar;
use Aws\BedrockAgentCore\BedrockAgentCoreClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerWebSearchClient();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->shareLiturgicalColor();
    }

    /**
     * Uses the same AWS credentials as the Bedrock provider, falling back to the
     * SDK's default credential chain when no keys are configured.
     */
    protected function registerWebSearchClient(): void
    {
        $this->app->singleton(BedrockAgentCoreClient::class, function (): BedrockAgentCoreClient {
            $bedrock = config('ai.providers.bedrock');

            $credentials = filled($bedrock['access_key_id'] ?? null) ? ['credentials' => array_filter([
                'key' => $bedrock['access_key_id'],
                'secret' => $bedrock['secret_access_key'],
                'token' => $bedrock['session_token'] ?? null,
            ])] : [];

            return new BedrockAgentCoreClient([
                'region' => config('assistant.web_search.region'),
                'version' => 'latest',
                'http' => ['timeout' => 20],
                ...$credentials,
            ]);
        });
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Admins pass every gate; everyone else falls through to normal checks.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(fn (User $user): ?bool => $user->hasRole(RoleName::Admin) ? true : null);
    }

    /**
     * Share the liturgical color with all views.
     */
    protected function shareLiturgicalColor(): void
    {
        View::composer('*', function ($view): void {
            $liturgicalCalendar = app(LiturgicalCalendar::class);
            $view->with('liturgicalColor', $liturgicalCalendar->colorAt(now()));
        });
    }
}
