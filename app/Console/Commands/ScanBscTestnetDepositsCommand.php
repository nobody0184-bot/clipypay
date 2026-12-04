<?php

namespace App\Console\Commands;

use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\BscUsdtDepositScanner;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Blockchain\DepositScanException;
use App\Services\Ledger\DepositCreditException;
use Illuminate\Console\Command;

class ScanBscTestnetDepositsCommand extends Command
{
    protected $signature = 'blockchain:scan-deposits';

    protected $description = 'Scan a bounded range of BSC Testnet USDT Transfer events';

    public function handle(BscUsdtDepositScanner $scanner): int
    {
        try {
            $result = $scanner->scan();
        } catch (BscRpcException|DepositReceiptMismatchException|DepositScanException|DepositCreditException $exception) {
            $this->error('Deposit scan failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('BSC Testnet deposit scan complete.');
        $this->line('Chain ID: '.$result['chain_id']);
        $this->line('Latest block: '.$result['latest_block']);

        if ($result['from_block'] === null) {
            $this->line('No new blocks to scan.');
        } else {
            $this->line('Scanned blocks: '.$result['from_block'].'-'.$result['to_block']);
        }

        $this->line('Transfer logs: '.$result['logs_found']);
        $this->line('Deposits created: '.$result['created']);
        $this->line('Deposits updated: '.$result['updated']);
        $this->line('Ledger credits posted: '.$result['credits_posted']);
        $this->line('Verified token decimals: '.$result['token_decimals']);
        $this->line('Confirmations required: '.$result['confirmations_required']);

        return self::SUCCESS;
    }
}
