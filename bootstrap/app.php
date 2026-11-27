<?php

use App\Http\Middleware\ConvertEasternArabicNumbers;
use App\Http\Middleware\EncryptCookies;
use App\Models\AliExpressSetting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies as BaseEncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Support\Facades\Log;
use Webkul\Core\Http\Middleware\SecureHeaders;
use Webkul\Installer\Http\Middleware\CanInstall;

spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'Webkul\\MobileApi\\')) {
        $file = __DIR__.'/../packages/Webkul/MobileApi/src/'.str_replace('\\', '/', substr($class, 17)).'.php';
        if (file_exists($file)) {
            require_once $file;
        }
    } elseif (str_starts_with($class, 'GraphQL\\')) {
        $file = __DIR__.'/../vendor/webonyx/graphql-php/src/'.str_replace('\\', '/', substr($class, 8)).'.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        /**
         * Remove the default Laravel middleware that prevents requests during maintenance mode. There are three
         * middlewares in the shop that need to be loaded before this middleware. Therefore, we need to remove this
         * middleware from the list and add the overridden middleware at the end of the list.
         *
         * As of now, this has been added in the Admin and Shop providers. I will look for a better approach in Laravel 11 for this.
         */
        $middleware->remove(PreventRequestsDuringMaintenance::class);

        /**
         * Remove the default Laravel middleware that converts empty strings to null. First, handle all nullable cases,
         * then remove this line.
         */
        $middleware->remove(ConvertEmptyStringsToNull::class);

        $middleware->append(SecureHeaders::class);
        $middleware->append(CanInstall::class);
        $middleware->append(ConvertEasternArabicNumbers::class);

        /**
         * Add the overridden middleware at the end of the list.
         */
        $middleware->replaceInGroup('web', BaseEncryptCookies::class, EncryptCookies::class);

        $middleware->validateCsrfTokens(except: [
            'stripe/*',
            'aliexpress/webhook',
            'aliexpress/receiveCallBack',
            'graphql',
        ]);

        $trustedProxies = env('TRUSTED_PROXIES');
        if ($trustedProxies) {
            $middleware->trustProxies(at: array_map('trim', explode(',', $trustedProxies)));
        } else {
            $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        }
    })
    ->withSchedule(function (Schedule $schedule) {
        try {
            if (Schema::hasTable('aliexpress_settings')) {
                $settings = AliExpressSetting::current();
                if ($settings && $settings->sync_enabled) {
                    $frequency = $settings->sync_schedule ?? 'daily';

                    $event = $schedule->command('aliexpress:sync-products --all --queue')
                        ->withoutOverlapping(120)
                        ->runInBackground()
                        ->onOneServer();

                    switch ($frequency) {
                        case 'twice-daily':
                            $event->twiceDaily(3, 15);
                            break;
                        case 'daily':
                        default:
                            $event->dailyAt('03:30');
                            break;
                    }
                }

                // Process deferred indexes every 15 minutes
                $schedule->command('aliexpress:sync-products --process-deferred-index')
                    ->everyFifteenMinutes()
                    ->withoutOverlapping()
                    ->runInBackground();
            }
        } catch (Throwable $e) {
            Log::warning('Schedule registration skipped or failed: '.$e->getMessage());
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
