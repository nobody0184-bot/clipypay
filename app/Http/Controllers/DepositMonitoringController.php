<?php

namespace App\Http\Controllers;

use App\Models\BlockchainScanCursor;
use App\Models\Deposit;
use App\Services\Blockchain\BscAddress;
use App\Services\Blockchain\TokenAmountFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DepositMonitoringController extends Controller
{
    public function index(Request $request, TokenAmountFormatter $amountFormatter): View
    {
        $status = $request->query('status');
        abort_unless($status === null || in_array($status, [
            Deposit::STATUS_PENDING,
            Deposit::STATUS_CONFIRMED,
            Deposit::STATUS_FAILED,
            Deposit::STATUS_UNMATCHED,
        ], true), 404);

        $configuredContract = config('services.bsc.usdt_contract_address');
        $contractConfigured = config('services.bsc.network') === 'testnet'
            && (int) config('services.bsc.chain_id') === 97
            && is_string($configuredContract)
            && BscAddress::isValid($configuredContract);
        $contract = $contractConfigured ? strtolower($configuredContract) : null;
        $baseQuery = Deposit::query()->where('chain_id', 97);

        if ($contract) {
            $baseQuery->where('token_contract', $contract);
        } else {
            $baseQuery->whereRaw('1 = 0');
        }

        $counts = ['all' => (clone $baseQuery)->count()];

        foreach ([
            Deposit::STATUS_PENDING,
            Deposit::STATUS_CONFIRMED,
            Deposit::STATUS_FAILED,
            Deposit::STATUS_UNMATCHED,
        ] as $depositStatus) {
            $counts[$depositStatus] = (clone $baseQuery)->where('status', $depositStatus)->count();
        }

        $deposits = (clone $baseQuery)
            ->with(['merchant', 'wallet'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('block_number')
            ->latest('log_index')
            ->paginate(15)
            ->withQueryString();
        $formattedAmounts = $deposits->getCollection()->mapWithKeys(
            fn (Deposit $deposit) => [
                $deposit->id => $amountFormatter->format($deposit->amount_raw, $deposit->token_decimals),
            ]
        );

        $cursor = $contract
            ? BlockchainScanCursor::query()
                ->where('network', 'BSC Testnet')
                ->where('chain_id', 97)
                ->where('token_contract', $contract)
                ->first()
            : null;

        return view('deposits.index', [
            'deposits' => $deposits,
            'formattedAmounts' => $formattedAmounts,
            'counts' => $counts,
            'selectedStatus' => $status,
            'contractConfigured' => $contractConfigured,
            'contractAddress' => $contract,
            'lastScannedBlock' => $cursor?->last_scanned_block,
            'lastScannedAt' => $cursor?->last_scanned_at,
            'explorerUrl' => rtrim((string) config('services.bsc.explorer_url'), '/'),
            'confirmationsRequired' => (int) config('services.bsc.confirmations_required', 12),
            'tokenDecimals' => (int) config('services.bsc.usdt_decimals', 18),
        ]);
    }
}
