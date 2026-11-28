<?php

namespace App\Providers;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SandboxPaymentGateway;
use App\Services\Streaming\LiveKitProvider;
use App\Services\Streaming\MockStreamingProvider;
use App\Services\Streaming\StreamingProvider;
use App\Services\Videos\DevelopmentVideoProcessor;
use App\Services\Videos\VideoProcessor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StreamingProvider::class, function (): StreamingProvider {
            return config('streaming.mode') === 'livekit'
                ? app(LiveKitProvider::class)
                : app(MockStreamingProvider::class);
        });
        $this->app->bind(PaymentGateway::class, SandboxPaymentGateway::class);
        $this->app->bind(VideoProcessor::class, function (): VideoProcessor {
            if (config('videos.processor') === 'development') {
                return app(DevelopmentVideoProcessor::class);
            }

            $class = config('videos.processor_class');
            if (! is_string($class) || ! is_subclass_of($class, VideoProcessor::class)) {
                throw new LogicException('VIDEO_PROCESSOR_CLASS must implement the VideoProcessor interface.');
            }

            return app($class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api-auth', static fn (Request $request): Limit => Limit::perMinute(8)->by((string) $request->ip()));
        RateLimiter::for('api-write', static fn (Request $request): Limit => Limit::perMinute(60)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('admin-login', static fn (Request $request): Limit => Limit::perMinute(5)->by(strtolower((string) $request->input('identifier')).'|'.$request->ip()));
        RateLimiter::for('admin-write', static fn (Request $request): Limit => Limit::perMinute(30)->by((string) ($request->user('admin')?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('admin-password', static fn (Request $request): Limit => Limit::perMinute(5)->by((string) ($request->user('admin')?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()));
        RateLimiter::for('admin-mfa', static fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->session()->get('admin_mfa_challenge.admin_id', 'guest').'|'.$request->ip()));
    }
}
