<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    // We map only core auth events if/when needed. Keep this minimal.
    protected $listen = [];

    protected $subscribe = [];
}
