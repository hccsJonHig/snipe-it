<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

// Core auth events
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Failed;

// Your listeners/subscribers
use App\Listeners\LogSuccessfulLogin;
use App\Listeners\LogFailedLogin;
use App\Listeners\CheckoutableListener;
use App\Listeners\LogListener;

class EventServiceProviderFixed extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Login::class => [
            LogSuccessfulLogin::class,
        ],
        Failed::class => [
            LogFailedLogin::class,
        ],
        // No AssetUpdatedEvent mapping here.
    ];

    /**
     * The subscriber classes to register.
     *
     * @var array<int, class-string>
     */
    protected $subscribe = [
        LogListener::class,
        CheckoutableListener::class,
    ];
}
