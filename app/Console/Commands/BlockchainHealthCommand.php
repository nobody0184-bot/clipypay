<?php

namespace App\Console\Commands;

use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\BscRpcService;
use Illuminate\Console\Command;

class BlockchainHealthCommand extends Command
{
    protected $signature = 'blockchain:health';

    protected $description = 'Check the configured BNB Smart Chain Testnet RPC connection';

    public function handle(BscRpcService $bscRpc): int
    {
        try {
            $status = $bscRpc->getNetworkStatus();
        } catch (BscRpcException $exception) {
            $this->error('Connection: Failed');
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Connection: Connected');
        $this->line('Network: '.$status['network_name']);
        $this->line('Chain ID: '.$status['chain_id']);
        $this->line('Latest block: '.$status['latest_block']);
        $this->line('Native currency: '.$status['native_currency']);
        $this->line('RPC response: '.$status['response_time_ms'].' ms');

        return self::SUCCESS;
    }
}
