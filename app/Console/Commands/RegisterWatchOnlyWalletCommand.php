<?php

namespace App\Console\Commands;

use App\Models\Merchant;
use App\Services\Wallets\WatchOnlyWalletRegistrar;
use Illuminate\Console\Command;
use InvalidArgumentException;

class RegisterWatchOnlyWalletCommand extends Command
{
    protected $signature = 'wallets:watch-address
                            {merchant_id : Existing merchant database ID}
                            {address : Public BSC Testnet address}
                            {owner_reference : Opaque customer or merchant reference}
                            {--owner-type=customer : Owner type: customer or merchant}';

    protected $description = 'Register a public BSC Testnet address for read-only deposit monitoring';

    public function handle(WatchOnlyWalletRegistrar $registrar): int
    {
        $merchant = Merchant::query()->find($this->argument('merchant_id'));

        if (! $merchant) {
            $this->error('Merchant not found.');

            return self::FAILURE;
        }

        try {
            $wallet = $registrar->register(
                $merchant,
                (string) $this->argument('address'),
                (string) $this->option('owner-type'),
                (string) $this->argument('owner_reference'),
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Watch-only BSC Testnet address is registered.');
        $this->line('Merchant ID: '.$merchant->getKey());
        $this->line('Wallet ID: '.$wallet->getKey());
        $this->line('Address: '.$wallet->address);

        return self::SUCCESS;
    }
}
