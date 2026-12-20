<?php

namespace App\Providers;

use App\Contracts\Agency\BusinessFinder;
use App\Contracts\AI\StructuredOutputProvider;
use App\Contracts\Image\ImageEnhancementProvider;
use App\Contracts\Media\MediaStorage;
use App\Contracts\Music\MusicGenerationProvider;
use App\Contracts\Panorama\PanoramaGenerationProvider;
use App\Contracts\Video\VideoGenerationProvider;
use App\Contracts\Video\VideoRenderer;
use App\Models\User;
use App\Services\Agency\Discovery\AgentFinder;
use App\Services\Agency\Discovery\MindcaseFinder;
use App\Services\Agency\Discovery\PeopleFinder;
use App\Services\Agency\Discovery\WebsiteEmailLookup;
use App\Services\AI\OpenAIProvider;
use App\Services\Billing\EntitlementService;
use App\Services\Domains\BrandPresenter;
use App\Services\Domains\PublicUrl;
use App\Services\Image\OpenAIImageProvider;
use App\Services\Media\CloudinaryMediaStorage;
use App\Services\Music\FalMusicProvider;
use App\Services\Panorama\SkyboxPanoramaProvider;
use App\Services\Platform\PlatformSettings;
use App\Services\Video\FalVideoProvider;
use App\Services\Video\Render\FfmpegVideoRenderer;
use App\Services\Voice\AiCallingSettings;
use App\Services\Voice\Providers\RetellVoiceProvider;
use App\Services\Voice\VoiceProviderInterface;
use App\Support\ProviderConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderConfiguration::class);
        $this->app->singleton(PlatformSettings::class);
        $this->app->scoped(EntitlementService::class);
        $this->app->scoped(PublicUrl::class);
        $this->app->scoped(BrandPresenter::class);
        $this->app->bind(MediaStorage::class, CloudinaryMediaStorage::class);
        $this->app->bind(StructuredOutputProvider::class, OpenAIProvider::class);
        $this->app->bind(BusinessFinder::class, fn (): MindcaseFinder => new MindcaseFinder(
            apiKey: config('services.mindcase.key'),
            baseUrl: (string) config('services.mindcase.base_url'),
        ));
        $this->app->bind(PeopleFinder::class, fn (): PeopleFinder => new PeopleFinder(
            apiKey: config('services.mindcase.key'),
            baseUrl: (string) config('services.mindcase.base_url'),
        ));
        $this->app->bind(AgentFinder::class, fn (): AgentFinder => new AgentFinder(
            apiKey: config('services.mindcase.key'),
            baseUrl: (string) config('services.mindcase.base_url'),
        ));
        $this->app->bind(VoiceProviderInterface::class, RetellVoiceProvider::class);
        $this->app->bind(WebsiteEmailLookup::class, fn (): WebsiteEmailLookup => new WebsiteEmailLookup(
            apiKey: config('services.mindcase.key'),
            baseUrl: (string) config('services.mindcase.base_url'),
        ));
        $this->app->bind(PanoramaGenerationProvider::class, SkyboxPanoramaProvider::class);
        $this->app->bind(VideoGenerationProvider::class, FalVideoProvider::class);
        $this->app->bind(MusicGenerationProvider::class, FalMusicProvider::class);
        $this->app->bind(VideoRenderer::class, FfmpegVideoRenderer::class);
        $this->app->bind(ImageEnhancementProvider::class, OpenAIImageProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings saved in the admin console override the server's. Skipped while
        // config is being cached, so saved keys are never written into that file.
        if (! $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            $this->app->make(PlatformSettings::class)->apply();
        }

        // Queue workers run for days: pick up changes before each job.
        Queue::before(fn () => $this->app->make(PlatformSettings::class)->apply());

        // Without Redis, Horizon cannot run: `composer run dev` then needs a plain
        // worker on every queue the app uses, not only `default`.
        if (config('queue.default') !== 'redis') {
            DevCommands::except('horizon');
            DevCommands::artisan('queue:listen --queue=default,ai-analysis,panorama,media,video-generation,imports,enhance,video-rendering,analytics --tries=1 --timeout=0', 'queue');
        }

        $this->app->make(AiCallingSettings::class)->applyToConfig();

        $this->configureDefaults();

        // Platform administrators (admin console). Not a workspace role.
        Gate::define('admin', fn (User $user): bool => (bool) $user->is_admin);

        RateLimiter::for('test-calls', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->currentAccessToken()->id ?? $request->ip()));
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
}
