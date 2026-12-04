<?php

namespace Database\Seeders;

use App\Models\Merchant;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DemoDashboardSeeder extends Seeder
{
    public function run(): void
    {
        $merchants = collect([
            ['name' => 'Northstar Commerce', 'status' => 'active', 'website' => 'northstar.example'],
            ['name' => 'Fieldnote Digital', 'status' => 'active', 'website' => 'fieldnote.example'],
            ['name' => 'Studio Meridian', 'status' => 'pending', 'website' => 'meridian.example'],
        ])->mapWithKeys(fn (array $merchant) => [
            $merchant['name'] => Merchant::firstOrCreate(['name' => $merchant['name']], $merchant),
        ]);

        $samples = [
            ['deposit', 2480.00, 'confirmed', 0, 'Northstar Commerce', 1],
            ['payout', 760.50, 'confirmed', 0, 'Fieldnote Digital', 1],
            ['deposit', 1250.00, 'processing', 0, 'Fieldnote Digital', 2],
            ['deposit', 890.25, 'confirmed', 0, 'Northstar Commerce', 2],
            ['payout', 420.00, 'failed', 0, 'Northstar Commerce', 3],
            ['deposit', 3200.00, 'confirmed', 0, 'Fieldnote Digital', 4],
            ['payout', 540.00, 'confirmed', 0, 'Fieldnote Digital', 5],
            ['deposit', 675.00, 'confirmed', 0, 'Northstar Commerce', 6],
        ];

        foreach ($samples as $index => [$type, $amount, $status, $confirmations, $merchantName, $daysAgo]) {
            $id = sprintf('DEMO-%s-%04d', strtoupper(substr($type, 0, 3)), $index + 1);
            $transaction = Transaction::firstOrNew(['transaction_id' => $id]);
            $transaction->fill([
                'merchant_id' => $merchants[$merchantName]->id,
                'type' => $type,
                'amount' => $amount,
                'asset' => 'USDT BEP20',
                'network' => 'BSC Testnet',
                'status' => $status,
                'confirmations' => $confirmations,
                'tx_hash' => null,
            ]);
            $transaction->created_at = Carbon::now()->subDays($daysAgo)->setTime(10 + $index, 15);
            $transaction->updated_at = $transaction->created_at;
            $transaction->save();
        }
    }
}
