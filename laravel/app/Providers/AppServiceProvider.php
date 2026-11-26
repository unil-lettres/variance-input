<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImageManager::class, function ($app) {
            $driver = extension_loaded('imagick') ? new ImagickDriver() : new GdDriver();
            return new ImageManager($driver);
        });
    }

    public function boot(): void
    {
        // Registered through mounted application code in the isolated local lane.
        // The middleware gates only the exact report path before session loading.
        $this->callAfterResolving(\Illuminate\Contracts\Http\Kernel::class, function ($kernel) {
            $kernel->prependMiddlewareToGroup('web', \App\Http\Middleware\ReaderReportSession::class);
        });
        $appUrl = rtrim(config('app.url'), '/');
        $parsed = $appUrl ? parse_url($appUrl) : null;

        if (is_array($parsed) && isset($parsed['scheme'], $parsed['host'])) {
            $forcedRoot = $parsed['scheme'].'://'.$parsed['host'];
            if (isset($parsed['port'])) {
                $forcedRoot .= ':' . $parsed['port'];
            }
            URL::forceRootUrl($forcedRoot);
            URL::forceScheme($parsed['scheme']);
        } elseif (! empty($appUrl)) {
            URL::forceRootUrl($appUrl);
        }

        $basePath = admin_base_prefix();
        $appBaseUrl = rtrim($appUrl, '/') . admin_path();

        if ($appBaseUrl !== '') {
            config(['app.asset_url' => $appBaseUrl]);
        }

        View::share('appBasePath', $basePath);
        View::share('appBaseUrl', $appBaseUrl);
    }
}
