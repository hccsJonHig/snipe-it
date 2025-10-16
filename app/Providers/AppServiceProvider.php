<?php

namespace App\Providers;

use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use App\Models\Asset as HardwareAsset;
use App\Observers\AssetObserver;

class AppServiceProvider extends ServiceProvider
{
	public function updated(Asset $asset): void
	{
	    \Log::info('AssetObserver HIT', ['id' => $asset->id]);   // <- add/keep this
   	 // ...rest of your code...
	}



    public function boot(UrlGenerator $url)
    {
        // Honor APP_URL / APP_FORCE_TLS
        if ((strpos(env('APP_URL'), 'https://') === 0) || (env('APP_FORCE_TLS'))) {
            $url->forceScheme('https');
        }

        // Force root URL unless APP_ALLOW_INSECURE_HOSTS is set
        if (! env('APP_ALLOW_INSECURE_HOSTS')) {
            $url_parts = parse_url(config('app.url'));
            if ($url_parts && isset($url_parts['scheme'], $url_parts['host'])) {
                \URL::forceRootUrl(config('app.url'));
            } else {
                Log::error("Your APP_URL in your .env is misconfigured - it is: ".config('app.url'));
            }
        }

        \Illuminate\Pagination\Paginator::useBootstrap();
        Schema::defaultStringLength(191);

        // Register our asset observer (single, clean registration)
        Log::info('AppServiceProvider boot: registering AssetObserver (clean)');
        HardwareAsset::observe(AssetObserver::class);
    }

    public function register()
    {
        // (no changes)
    }
}
