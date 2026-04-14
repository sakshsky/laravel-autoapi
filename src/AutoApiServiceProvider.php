<?php

namespace Sakshamapp\AutoApi;

use Illuminate\Support\ServiceProvider;
use Sakshamapp\AutoApi\Console\DocsCommand;
use Sakshamapp\AutoApi\Console\InstallCommand;
use Sakshamapp\AutoApi\Console\ListCommand;

class AutoApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/autoapi.php', 'autoapi');

        $this->app->singleton('autoapi', function ($app) {
            return new AutoApiManager($app);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/autoapi.php' => config_path('autoapi.php'),
            ], 'autoapi-config');

            $this->commands([
                InstallCommand::class,
                ListCommand::class,
                DocsCommand::class,
            ]);
        }

        $this->registerModelsFromConfig();
    }

    protected function registerModelsFromConfig(): void
    {
        $models = config('autoapi.models', []);
        if (empty($models)) return;

        $this->app->make('autoapi')->register($models);
    }
}
