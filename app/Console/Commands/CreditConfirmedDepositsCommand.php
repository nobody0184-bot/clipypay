<?php

namespace App\Console\Commands;

use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Ledger\DepositCreditException;
use App\Services\Ledger\DepositCreditService;
use Illuminate\Console\Command;

class CreditConfirmedDepositsCommand extends Command
{
    protected $signature = 'ledger:credit-confirmed-deposits
                            {--deposit= : Process one existing confirmed deposit ID}
                            {--limit=100 : Maximum confirmed deposits to process}';

    protected $description = 'Validate and idempotently post eligible confirmed deposits to the merchant ledger';

    public function handle(DepositCreditService $creditService): int
    {
        try {
            if ($this->option('deposit') !== null) {
                $depositId = $this->option('deposit');

                if (! ctype_digit((string) $depositId) || (int) $depositId < 1) {
                    $this->error('The deposit option must be a positive numeric ID.');

                    return self::INVALID;
                }

                $entry = $creditService->credit((int) $depositId);
                $this->info('Deposit credit is posted or was already posted.');
                $this->line('Journal entry: '.$entry->id);

                return self::SUCCESS;
            }

            $limit = (int) $this->option('limit');

            if ($limit < 1 || $limit > 1000) {
                $this->error('The limit must be between 1 and 1000.');

                return self::INVALID;
            }

            $count = $creditService->creditConfirmedUnposted($limit);
        } catch (BscRpcException|DepositReceiptMismatchException|DepositCreditException $exception) {
            $this->error('Deposit credit failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Deposit credits posted: {$count}");

        return self::SUCCESS;
    }
}
