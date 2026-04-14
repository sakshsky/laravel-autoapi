<?php

namespace Sakshamapp\AutoApi\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Sakshamapp\AutoApi\Facades\AutoApi;

class ListCommand extends Command
{
    protected $signature   = 'autoapi:list';
    protected $description = 'List all models registered with Laravel AutoApi';

    public function handle(): void
    {
        $registered = AutoApi::registeredModels();

        if (empty($registered)) {
            $this->warn('No models registered with AutoApi yet.');
            $this->line('  → Add models to config/autoapi.php or call AutoApi::register() in AppServiceProvider.');
            return;
        }

        $this->newLine();
        $this->line('  <fg=green;options=bold>Laravel AutoApi</> by SakshamApp — Registered Endpoints');
        $this->newLine();

        $rows = [];

        foreach ($registered as $modelClass => $opts) {
            $resource = $opts->as
                ?? Str::plural(Str::snake(class_basename($modelClass)));

            $prefix   = $opts->version
                ? "{$opts->prefix}/{$opts->version}"
                : $opts->prefix;

            $actions  = implode(', ', $opts->activeActions());
            $auth     = $opts->auth !== false ? '🔒 ' . (is_string($opts->auth) ? $opts->auth : 'sanctum') : 'public';
            $throttle = $opts->throttle !== false ? $opts->throttle : '—';
            $version  = $opts->version ?? '—';
            $policy   = $opts->policy ? 'yes' : 'no';

            $rows[] = [
                class_basename($modelClass),
                "/{$prefix}/{$resource}",
                $actions,
                $auth,
                $version,
                $throttle,
                $policy,
            ];
        }

        $this->table(
            ['Model', 'Base URL', 'Actions', 'Auth', 'Version', 'Throttle', 'Policy'],
            $rows
        );

        $this->newLine();
        $this->line(sprintf(
            '  <fg=green>%d</> model(s) registered  •  Docs: <href=https://github.com/sakshamapp/laravel-autoapi>github.com/sakshamapp/laravel-autoapi</>',
            count($registered)
        ));
        $this->newLine();
    }
}
