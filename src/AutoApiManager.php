<?php

namespace Sakshamapp\AutoApi;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Sakshamapp\AutoApi\DTOs\AutoApiOptions;
use Sakshamapp\AutoApi\Http\Controllers\AutoApiController;
use Sakshamapp\AutoApi\Exceptions\InvalidModelException;

class AutoApiManager
{
    /** @var array<string, AutoApiOptions> */
    protected array $registeredModels = [];

    public function __construct(protected $app) {}

    /**
     * Register one or more Eloquent models as REST API endpoints.
     *
     * @param  array|string  $models
     * @param  array         $globalOptions  Applied to all models in this batch
     */
    public function register(array|string $models, array $globalOptions = []): static
    {
        $models = is_string($models) ? [$models] : $models;

        foreach ($models as $key => $value) {
            [$modelClass, $rawOptions] = is_string($key) && is_array($value)
                ? [$key, array_merge($globalOptions, $value)]
                : [$value, $globalOptions];

            $this->validateModel($modelClass);
            $this->assertFillable($modelClass);

            // Guard: prevent duplicate registration
            if (isset($this->registeredModels[$modelClass])) {
                continue;
            }

            // If model uses HasAutoApi trait, merge its static config (lowest priority)
            if (method_exists($modelClass, 'autoApiOptions')) {
                $rawOptions = array_merge($modelClass::autoApiOptions(), $rawOptions);
            }

            $opts = AutoApiOptions::fromArray($rawOptions);

            $this->registerRoutes($modelClass, $opts);

            $this->registeredModels[$modelClass] = $opts;
        }

        return $this;
    }

    /** @return array<string, AutoApiOptions> */
    public function registeredModels(): array
    {
        return $this->registeredModels;
    }

    // ----------------------------------------------------------------
    // Validation
    // ----------------------------------------------------------------

    protected function validateModel(string $modelClass): void
    {
        if (!class_exists($modelClass)) {
            throw new InvalidModelException("Model [{$modelClass}] does not exist.");
        }

        if (!is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)) {
            throw new InvalidModelException("[{$modelClass}] must extend Eloquent Model.");
        }
    }

    protected function assertFillable(string $modelClass): void
    {
        if (empty((new $modelClass)->getFillable())) {
            throw new InvalidModelException(
                "Model [{$modelClass}] has no \$fillable properties defined. " .
                "Please add protected \$fillable = ['column1', 'column2'] to protect against mass assignment."
            );
        }
    }

    // ----------------------------------------------------------------
    // Route Registration
    // ----------------------------------------------------------------

    protected function registerRoutes(string $modelClass, AutoApiOptions $opts): void
    {
        $resourceName = $opts->as ?? Str::plural(Str::snake(class_basename($modelClass)));
        $middleware   = $this->buildMiddleware($opts);
        $prefix       = $opts->version ? "{$opts->prefix}/{$opts->version}" : $opts->prefix;
        $actions      = $opts->activeActions();

        // Unique route key — based on FQN to avoid any collision
        $routeKey = Str::slug(str_replace(['\\', '/'], '-', $modelClass), '-');

        Route::prefix($prefix)
            ->middleware($middleware)
            ->group(function () use ($resourceName, $modelClass, $actions, $opts, $routeKey) {
                $controller    = AutoApiController::class;
                $routeDefaults = ['model' => $modelClass, 'options' => $opts->toArray()];

                if (in_array('index', $actions)) {
                    Route::get($resourceName, [$controller, 'index'])
                        ->defaults('autoapi', $routeDefaults)
                        ->name("autoapi.{$routeKey}.index");
                }

                if (in_array('store', $actions)) {
                    Route::post($resourceName, [$controller, 'store'])
                        ->defaults('autoapi', $routeDefaults)
                        ->name("autoapi.{$routeKey}.store");
                }

                if (in_array('show', $actions)) {
                    Route::get("{$resourceName}/{id}", [$controller, 'show'])
                        ->defaults('autoapi', $routeDefaults)
                        ->name("autoapi.{$routeKey}.show");
                }

                if (in_array('update', $actions)) {
                    Route::match(['PUT', 'PATCH'], "{$resourceName}/{id}", [$controller, 'update'])
                        ->defaults('autoapi', $routeDefaults)
                        ->name("autoapi.{$routeKey}.update");
                }

                if (in_array('destroy', $actions)) {
                    Route::delete("{$resourceName}/{id}", [$controller, 'destroy'])
                        ->defaults('autoapi', $routeDefaults)
                        ->name("autoapi.{$routeKey}.destroy");
                }
            });
    }

    protected function buildMiddleware(AutoApiOptions $opts): array
    {
        $middleware = $opts->middleware;

        if ($opts->throttle !== false) {
            $middleware[] = "throttle:{$opts->throttle}";
        }

        if ($opts->auth !== false) {
            $guard       = is_string($opts->auth) ? $opts->auth : 'sanctum';
            $middleware[] = "auth:{$guard}";
        }

        return $middleware;
    }
}
