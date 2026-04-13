<?php

namespace DeGecko\NovaMultiFilter;

use Illuminate\Support\ServiceProvider;
use Laravel\Nova\Events\ServingNova;
use Laravel\Nova\Nova;

class MultiFilterServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Nova::serving(function (ServingNova $event) {
            Nova::script('multi-filter', __DIR__ . '/../dist/js/filter.js');
            Nova::style('multi-filter', __DIR__ . '/../dist/css/filter.css');
        });
    }
}