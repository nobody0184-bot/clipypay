<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\LedgerJournalEntry;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Blockchain\TokenAmountFormatter;
use App\Services\Ledger\LedgerBalanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantDashboardController extends Controller
{
    public function index(
        Request $request,
        TokenAmountFormatter $amountFormatter,
        LedgerBalanceService $ledgerBalances,
    ): View
    {
        $merchant = $this->merchant($request);
        $deposits = Deposit::query()
            ->where('merchant_id', $merchant->id)
            ->with('wallet')
            ->latest('block_number')
            ->limit(5)
            ->get();
        $ledgerEntries = LedgerJournalEntry::query()
            ->where('merchant_id', $merchant->id)
            ->with('postings.account')
            ->latest('posted_at')
            ->limit(5)
            ->get();

        return view('merchant.dashboard', [
            'merchant' => $merchant,
            'balances' => $ledgerBalances->forMerchant($merchant),
            'walletCount' => Wallet::query()->where('merchant_id', $merchant->id)->count(),
            'depositCount' => Deposit::query()->where('merchant_id', $merchant->id)->count(),
            'confirmedDepositCount' => Deposit::query()
                ->where('merchant_id', $merchant->id)
                ->where('status', Deposit::STATUS_CONFIRMED)
                ->count(),
            'transactionCount' => Transaction::query()->where('merchant_id', $merchant->id)->count(),
            'deposits' => $deposits,
            'formattedAmounts' => $deposits->mapWithKeys(
                fn (Deposit $deposit) => [
                    $deposit->id => $amountFormatter->format($deposit->amount_raw, $deposit->token_decimals),
                ],
            ),
            'transactions' => Transaction::query()
                ->where('merchant_id', $merchant->id)
                ->latest()
                ->limit(5)
                ->get(),
            'ledgerEntries' => $ledgerEntries,
            'ledgerAmounts' => $ledgerEntries->mapWithKeys(fn (LedgerJournalEntry $entry) => [
                    $entry->id => $amountFormatter->formatAtomic($entry->amount_atomic, $entry->token_decimals),
                ]),
            'hasDemoData' => Transaction::query()
                ->where('merchant_id', $merchant->id)
                ->where('transaction_id', 'like', 'DEMO-%')
                ->exists(),
        ]);
    }

    public function deposits(Request $request, TokenAmountFormatter $amountFormatter): View
    {
        $merchant = $this->merchant($request);
        $deposits = Deposit::query()
            ->where('merchant_id', $merchant->id)
            ->with('wallet')
            ->latest('block_number')
            ->latest('log_index')
            ->paginate(15);

        return view('merchant.deposits', [
            'deposits' => $deposits,
            'formattedAmounts' => $deposits->getCollection()->mapWithKeys(
                fn (Deposit $deposit) => [
                    $deposit->id => $amountFormatter->format($deposit->amount_raw, $deposit->token_decimals),
                ],
            ),
        ]);
    }

    public function wallets(Request $request): View
    {
        $merchant = $this->merchant($request);

        return view('merchant.wallets', [
            'wallets' => Wallet::query()
                ->where('merchant_id', $merchant->id)
                ->latest()
                ->paginate(15),
        ]);
    }

    public function transactions(Request $request, TokenAmountFormatter $amountFormatter): View
    {
        $merchant = $this->merchant($request);
        $ledgerEntries = LedgerJournalEntry::query()
            ->where('merchant_id', $merchant->id)
            ->with('postings.account')
            ->latest('posted_at')
            ->paginate(15);

        return view('merchant.transactions', [
            'transactions' => Transaction::query()
                ->where('merchant_id', $merchant->id)
                ->latest()
                ->paginate(15),
            'ledgerEntries' => $ledgerEntries,
            'ledgerAmounts' => $ledgerEntries->getCollection()->mapWithKeys(fn (LedgerJournalEntry $entry) => [
                $entry->id => $amountFormatter->formatAtomic($entry->amount_atomic, $entry->token_decimals),
            ]),
        ]);
    }

    public function profile(Request $request): View
    {
        return view('merchant.profile', [
            'merchant' => $this->merchant($request),
            'merchantUser' => $this->merchantUser($request),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'merchant_name' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'account_name' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $this->merchant($request)->update([
                'name' => trim($validated['merchant_name']),
                'website' => $validated['website'],
            ]);
            $this->merchantUser($request)->update([
                'name' => trim($validated['account_name']),
            ]);
        });

        return back()->with('status', 'Profile updated.');
    }

    public function security(): View
    {
        return view('merchant.security');
    }

    public function section(string $section): View
    {
        $sections = [
            'api-keys' => ['API keys', 'API key issuance and secret storage are not configured.'],
            'webhooks' => ['Webhooks', 'Webhook delivery and signature verification are not configured.'],
        ];

        abort_unless(isset($sections[$section]), 404);

        return view('merchant.section', [
            'sectionKey' => $section,
            'section' => $sections[$section],
        ]);
    }

    private function merchant(Request $request): Merchant
    {
        return $request->attributes->get('currentMerchant') ?? abort(403);
    }

    private function merchantUser(Request $request): MerchantUser
    {
        return $request->user('merchant') ?? abort(403);
    }
}
