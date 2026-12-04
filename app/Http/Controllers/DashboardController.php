<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\FinancialAuditLog;
use App\Models\LedgerJournalEntry;
use App\Models\Transaction;
use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\BscRpcService;
use App\Services\Blockchain\TokenAmountFormatter;
use App\Services\Ledger\LedgerBalanceService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        BscRpcService $bscRpc,
        LedgerBalanceService $ledgerBalances,
        TokenAmountFormatter $amountFormatter,
    ): View
    {
        $range = (int) $request->query('range', 7);
        abort_unless(in_array($range, [7, 30, 90], true), 404);
        $blockchainStatus = $this->blockchainStatus($bscRpc);

        $from = Carbon::today()->subDays($range - 1);
        $daily = Transaction::query()
            ->whereIn('status', ['confirmed', 'completed'])
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, type, SUM(amount) as total')
            ->groupBy('day', 'type')
            ->get()
            ->groupBy(fn ($row) => $row->day.'-'.$row->type);

        $labels = [];
        $depositSeries = [];
        $payoutSeries = [];

        for ($day = $from->copy(); $day->lte(Carbon::today()); $day->addDay()) {
            $key = $day->toDateString();
            $labels[] = $day->format($range === 7 ? 'D' : 'M j');
            $depositSeries[] = (string) ($daily->get($key.'-deposit')?->first()?->total ?? '0');
            $payoutSeries[] = (string) ($daily->get($key.'-payout')?->first()?->total ?? '0');
        }

        $ledgerEntries = LedgerJournalEntry::query()
            ->with(['merchant', 'postings.account'])
            ->latest('posted_at')
            ->limit(10)
            ->get();

        return view('dashboard.index', [
            'range' => $range,
            'ledgerSummary' => $ledgerBalances->adminSummary(),
            'ledgerEntries' => $ledgerEntries,
            'ledgerEntryCount' => LedgerJournalEntry::query()->count(),
            'ledgerAmounts' => $ledgerEntries->mapWithKeys(fn (LedgerJournalEntry $entry) => [
                $entry->id => $amountFormatter->formatAtomic($entry->amount_atomic, $entry->token_decimals),
            ]),
            'financialAuditLogs' => FinancialAuditLog::query()
                ->with(['merchant', 'journalEntry'])
                ->latest('id')
                ->limit(10)
                ->get(),
            'metrics' => [
                'transactions' => Transaction::query()->count(),
                'merchants' => Merchant::query()->where('status', 'active')->count(),
            ],
            'chartHasVolume' => Transaction::query()
                ->whereIn('status', ['confirmed', 'completed'])
                ->where('amount', '>', 0)
                ->exists(),
            'transactions' => Transaction::query()
                ->with('merchant')
                ->latest()
                ->limit(6)
                ->get(),
            'chart' => [
                'labels' => $labels,
                'deposits' => $depositSeries,
                'payouts' => $payoutSeries,
            ],
            'hasDemoData' => DB::table('transactions')->where('transaction_id', 'like', 'DEMO-%')->exists(),
            'blockchainStatus' => $blockchainStatus,
        ]);
    }

    private function blockchainStatus(BscRpcService $bscRpc): array
    {
        $lastSuccessfulAt = Cache::get('blockchain.bsc.last_successful_at');
        $status = [
            'connected' => false,
            'network_name' => 'BSC Testnet',
            'chain_id' => (int) config('services.bsc.chain_id'),
            'latest_block' => null,
            'native_currency' => config('services.bsc.native_currency'),
            'response_time_ms' => null,
            'last_successful_at' => $lastSuccessfulAt,
            'error' => null,
        ];

        try {
            $networkStatus = $bscRpc->getNetworkStatus();
            $lastSuccessfulAt = now()->toIso8601String();
            Cache::forever('blockchain.bsc.last_successful_at', $lastSuccessfulAt);

            return array_merge($status, $networkStatus, [
                'connected' => true,
                'last_successful_at' => $lastSuccessfulAt,
            ]);
        } catch (BscRpcException $exception) {
            $status['error'] = $exception->getMessage();

            return $status;
        }
    }

    public function section(string $section): View
    {
        $sections = [
            'transactions' => ['Transactions', 'Review payment activity and on-chain confirmation details.'],
            'payouts' => ['Payouts', 'Review and approve outgoing payment requests. No payout is sent from this dashboard.'],
            'merchants' => ['Merchants', 'Manage business accounts connected to ClipyPay.'],
            'api-keys' => ['API keys', 'Manage scoped API credentials. Secret values are shown only once when securely provisioned.'],
            'webhooks' => ['Webhooks', 'Configure signed event delivery to your application.'],
            'analytics' => ['Analytics', 'Explore settlement and payment activity across your workspace.'],
            'security' => ['Security', 'Review workspace access controls and session security.'],
            'settings' => ['Settings', 'Configure workspace details and supported payment networks.'],
            'support' => ['Support', 'Get help with your ClipyPay workspace.'],
        ];

        abort_unless(isset($sections[$section]), 404);

        return view('pages.section', [
            'sectionKey' => $section,
            'section' => $sections[$section],
            'transactions' => $section === 'transactions'
                ? Transaction::query()->with('merchant')->latest()->paginate(10)
                : collect(),
            'hasDemoData' => DB::table('transactions')->where('transaction_id', 'like', 'DEMO-%')->exists(),
        ]);
    }
}
