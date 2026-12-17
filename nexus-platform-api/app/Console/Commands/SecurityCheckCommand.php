<?php

namespace App\Console\Commands;

use App\Support\ProductionConfiguration;
use Illuminate\Console\Command;

class SecurityCheckCommand extends Command
{
    protected $signature = 'security:check';

    protected $description = 'Validate production security configuration before deployment.';

    public function handle(): int
    {
        if (! ProductionConfiguration::isProduction()) {
            $this->warn('APP_ENV is not "production"; checks are advisory and the command will exit successfully.');
            $this->line('Current APP_ENV: '.(string) config('app.env'));

            return self::SUCCESS;
        }

        $issues = ProductionConfiguration::issues();

        if ($issues === []) {
            $this->info('Production security configuration looks safe.');

            return self::SUCCESS;
        }

        $this->error('Unsafe production configuration detected:');

        foreach ($issues as $issue) {
            $this->line(' - '.$issue);
        }

        return self::FAILURE;
    }
}
