<?php

namespace Sakshamapp\AutoApi\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature   = 'autoapi:install';
    protected $description = 'Publish the AutoApi config file';

    public function handle(): void
    {
        $this->info('');
        $this->info('  Installing <fg=green>Laravel AutoApi</> by SakshamApp...');
        $this->info('');

        $this->callSilent('vendor:publish', ['--tag' => 'autoapi-config']);

        $this->info('  ✅  Config published → config/autoapi.php');
        $this->info('');
        $this->info('  Next steps:');
        $this->line('  1. Open config/autoapi.php and add your models');
        $this->line('  2. Or call AutoApi::register([...]) in AppServiceProvider::boot()');
        $this->line('  3. Run php artisan autoapi:list to see your endpoints');
        $this->info('');
    }
}
