<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdministratorHasTwoFactor;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use App\Observers\ExperienceEmbeddingCleanup;
use App\Observers\ExperienceEmbeddingObserver;
use App\Services\Ai\AiManager;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Singleton: los drivers registrados con extend() valen durante toda la petición.
        $this->app->singleton(AiManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAssistantRateLimit();
        $this->configureEmbeddingSync();

        // Las actualizaciones de componentes Livewire también respetan el 2FA obligatorio
        // de las cuentas administradoras, según la página donde se montó el componente.
        Livewire::addPersistentMiddleware([EnsureAdministratorHasTwoFactor::class]);

        Gate::define('accessAdministration', fn (User $user): bool => $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('admin.access'));
    }

    /**
     * Sincronización del índice de embeddings con la moderación (SCRUM-193), sin tocar
     * los modelos. ExperienceEmbeddingObserver corre después del commit; la limpieza
     * previa a un borrado físico corre en línea, porque la FK de los embeddings es
     * restrictOnDelete. Guía: docs/ai/embeddings.md.
     */
    private function configureEmbeddingSync(): void
    {
        Experience::observe(ExperienceEmbeddingObserver::class);
        Experience::forceDeleting(fn (Experience $experience) => $this->app->make(ExperienceEmbeddingCleanup::class)->experienceForceDeleting($experience));
        ExperienceRevision::deleting(fn (ExperienceRevision $revision) => $this->app->make(ExperienceEmbeddingCleanup::class)->revisionDeleting($revision));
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
     * Límite de consultas al asistente de IA (SCRUM-200), usado por la ruta assistant.ask
     * con throttle:assistant. Dos topes por usuario (por minuto y por día), con claves
     * distintas; la IP solo si no hay usuario. Los valores se leen de config('ai.assistant')
     * en cada petición, y nunca bajan de 1. Al pasarse: 429 JSON con Retry-After.
     */
    private function configureAssistantRateLimit(): void
    {
        RateLimiter::for('assistant', function (Request $request): array {
            $key = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
            $response = fn (Request $request, array $headers): JsonResponse => response()->json([
                'message' => (string) config('ai.messages.rate_limited'),
                'retry_after' => (int) ($headers['Retry-After'] ?? 60),
            ], 429, $headers);

            return [
                Limit::perMinute(max(1, (int) config('ai.assistant.rate_limit_per_minute', 10)))
                    ->by('assistant-minute:'.$key)
                    ->response($response),
                Limit::perDay(max(1, (int) config('ai.assistant.rate_limit_per_day', 200)))
                    ->by('assistant-day:'.$key)
                    ->response($response),
            ];
        });
    }
}
