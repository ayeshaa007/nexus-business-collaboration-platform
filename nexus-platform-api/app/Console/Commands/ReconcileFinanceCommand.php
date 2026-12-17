<?php

namespace App\Console\Commands;

use App\Services\FinanceReconciliationService;
use Illuminate\Console\Command;

class ReconcileFinanceCommand extends Command
{
    protected $signature = 'finance:reconcile';

    protected $description = 'Audit wallets, transactions, escrows, and double-entry ledger records for inconsistencies.';

    public function handle(FinanceReconciliationService $reconciliation): int
    {
        $issues = $reconciliation->issues();

        if ($issues === []) {
            $this->info('Financial records are consistent.');

            return self::SUCCESS;
        }

        $this->error(count($issues).' financial inconsistency(ies) detected:');

        foreach ($issues as $issue) {
            $this->line(' - '.$issue);
        }

        return self::FAILURE;
    }
}
