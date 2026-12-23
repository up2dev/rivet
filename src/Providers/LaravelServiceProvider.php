<?php

namespace Rivet\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Rivet\Console\Commands;
use Rivet\Contracts\Auth\LoginChallenger;
use Rivet\Data\Models\Auth\AccessToken;
use Rivet\Http\Middleware\Authenticate;
use Rivet\Http\Middleware\DataValidate;
use Rivet\Http\Middleware\QueryStringToConfig;
use Rivet\Http\Middleware\ResolvePendingTwoFactorToken;
use Rivet\Services\TwoFactorLoginChallenger;

class LaravelServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__.'/../..';

    private const CONFIGS = [
        'auth', 'crud', 'frontend', 'logs', 'mail', 'paginator', 'permissions',
        'query', 'sanctum', 'sendmail', 'storage', 'two_factor',
    ];

    public function register(): void
    {
        foreach (self::CONFIGS as $config) {
            $this->mergeConfigFrom(self::ROOT."/config/{$config}.php", $config);
        }

        $this->app->bind(LoginChallenger::class, TwoFactorLoginChallenger::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(self::ROOT.'/database/migrations');
        $this->loadTranslationsFrom(self::ROOT.'/resources/lang', 'rivet');
        $this->loadViewsFrom(self::ROOT.'/resources/views', 'rivet');

        Sanctum::usePersonalAccessTokenModel(AccessToken::class);

        // Identifies the entries logged by a same process, possibly across
        // several applications.
        config(['logs.process' => request('lproc', uniqid())]);

        if (config('logs.sql_duration')) {
            DB::enableQueryLog();
        }

        $this->registerRateLimiters();
        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([
                Commands\CreateRoleCommand::class,
                Commands\CreateUserCommand::class,
                Commands\ImportUsersCommand::class,
                Commands\MakeCrudCommand::class,
                Commands\ResetTwoFactorCommand::class,
                Commands\SyncPermissionsCommand::class,
            ]);
        }
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('rivet.login', fn (Request $request) => Limit::perMinute(
            (int) config('auth.login_throttle')
        )->by('login|'.Str::lower((string) $request->input('login')).'|'.$request->ip()));

        // By user: a new pending token does not reset the count.
        RateLimiter::for('rivet.2fa', function (Request $request) {
            $user = $request->attributes->get('two_factor_pending_user')
                ?? $request->user('sanctum');

            return Limit::perMinute((int) config('two_factor.throttle'))
                ->by('2fa|'.($user->id ?? $request->ip()));
        });
    }

    private function registerRoutes(): void
    {
        Route::pushMiddlewareToGroup('api', QueryStringToConfig::class);
        Route::aliasMiddleware('dataValidation', DataValidate::class);
        Route::aliasMiddleware('rivet.auth', Authenticate::class);
        Route::aliasMiddleware('resolvePendingTwoFactor', ResolvePendingTwoFactorToken::class);

        Route::middleware('api')
            ->prefix('api')
            ->group(self::ROOT.'/routes/api.php');
    }
}
