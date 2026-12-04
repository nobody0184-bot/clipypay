<?php

namespace App\Console\Commands;

use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Ledger\DepositCreditException;
use App\Services\Ledger\DepositReconciliationService;
use Illuminate\Console\Command;

class ReconcileBscDepositsCommand extends Command
{
    protected $signature = 'blockchain:reconcile-deposits {--limit=100 : Maximum credited deposits to check}';

    protected $description = 'Reconcile credited deposits against canonical BSC Testnet receipts';

    public function handle(DepositReconciliationService $reconciliation): int
    {
        try {
            $result = $reconciliation->reconcileConfirmed((int) $this->option('limit'));
        } catch (BscRpcException|DepositReceiptMismatchException|DepositCreditException $exception) {
            $this->error('Deposit reconciliation failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Credited deposits checked: '.$result['checked']);
        $this->line('Credits reversed: '.$result['reversed']);
        $this->line('Canonical inclusions updated: '.$result['updated']);

        return self::SUCCESS;
    }
}
