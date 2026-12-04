<?php

namespace Tests\Feature;

use App\Models\BlockchainScanCursor;
use App\Models\Deposit;
use App\Models\DepositLedgerReference;
use App\Models\FinancialAuditLog;
use App\Models\LedgerAccount;
use App\Models\LedgerJournalEntry;
use App\Models\LedgerPosting;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\User;
use App\Services\Blockchain\BscAddress;
use App\Services\Blockchain\BscUsdtDepositScanner;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Blockchain\TransferLogDecoder;
use App\Services\Ledger\DepositCreditException;
use App\Services\Ledger\DepositCreditService;
use App\Services\Ledger\DepositReconciliationService;
use App\Services\Ledger\LedgerBalanceService;
use App\Services\Ledger\LedgerPostingService;
use Brick\Math\BigInteger;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MerchantLedgerTest extends TestCase
{
    use RefreshDatabase;

    private array $rpcReceipts = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.bsc.network' => 'testnet',
            'services.bsc.chain_id' => 97,
            'services.bsc.rpc_url' => 'https://bsc-testnet.example.test',
            'services.bsc.logs_rpc_url' => null,
            'services.bsc.usdt_contract_address' => $this->address('c'),
            'services.bsc.usdt_decimals' => 18,
            'services.bsc.confirmations_required' => 1,
            'services.bsc.scan_batch_size' => 10,
            'services.bsc.scan_start_block' => 100,
            'services.bsc.scan_retries' => 1,
            'services.bsc.scan_retry_delay_ms' => 0,
            'services.bsc.pending_refresh_batch_size' => 10,
            'services.bsc.timeout' => 5,
            'services.bsc.connect_timeout' => 3,
        ]);
    }

    public function test_confirmed_deposit_posts_exact_balanced_credit_once(): void
    {
        $merchant = $this->merchant('Credit Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);

        $entry = app(DepositCreditService::class)->credit($deposit->id);
        $balances = app(LedgerBalanceService::class)->forMerchant($merchant);

        $this->assertSame('deposit_credit', $entry->entry_type);
        $this->assertSame('10000000000000000000', $entry->amount_atomic);
        $this->assertDatabaseCount('deposit_ledger_references', 1);
        $this->assertDatabaseCount('ledger_journal_entries', 1);
        $this->assertDatabaseCount('ledger_postings', 2);
        $this->assertDatabaseHas('ledger_accounts', [
            'merchant_id' => $merchant->id,
            'bucket' => 'available',
            'balance_atomic' => '10000000000000000000',
        ]);
        $this->assertSame('10', $balances[0]['available']);
        $this->assertSame('10', $balances[0]['total_deposits']);
        $this->assertSame('0', $balances[0]['pending']);
        $this->assertSame('0', $balances[0]['reserved']);
        $this->assertSame('0', $balances[0]['total_withdrawals']);
        $this->assertBalanced($entry);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('financial_audit_logs', 1);
        $adminSummary = app(LedgerBalanceService::class)->adminSummary();
        $this->assertSame('10', $adminSummary['assets'][0]['available']);
        $this->assertSame('10', $adminSummary['merchants'][0]['balances'][0]['available']);

        $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Merchant balances by asset')
            ->assertSee('Individual merchant balances')
            ->assertSee($merchant->name)
            ->assertSee('10');
    }

    public function test_repeated_scanner_execution_does_not_duplicate_deposit_or_credit(): void
    {
        $merchant = $this->merchant('Scanner Merchant');
        $deposit = $this->deposit($merchant);
        $log = $deposit->raw_metadata['log'];
        $receipt = $this->receipt($deposit);
        $this->fakeRpc([$deposit], [$log], [$deposit->transaction_hash => $receipt]);

        $scanner = app(BscUsdtDepositScanner::class);
        $scanner->scan();
        BlockchainScanCursor::query()->sole()->update(['next_block' => 100]);
        $scanner->scan();

        $this->assertDatabaseCount('deposits', 1);
        $this->assertDatabaseCount('deposit_ledger_references', 1);
        $this->assertDatabaseCount('ledger_journal_entries', 1);
        $this->assertDatabaseCount('ledger_postings', 2);
        $this->assertDatabaseHas('ledger_accounts', [
            'merchant_id' => $merchant->id,
            'bucket' => 'available',
            'balance_atomic' => '10000000000000000000',
        ]);
    }

    public function test_duplicate_credit_service_call_returns_existing_entry(): void
    {
        $merchant = $this->merchant('Idempotent Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        $service = app(DepositCreditService::class);

        $first = $service->credit($deposit->id);
        $second = $service->credit($deposit->id);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('ledger_journal_entries', 1);
        $this->assertDatabaseCount('ledger_postings', 2);
        $this->assertDatabaseCount('deposit_ledger_references', 1);
    }

    public function test_admin_adjustments_are_balanced_audited_and_idempotent(): void
    {
        $merchant = $this->merchant('Adjusted Merchant');
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(LedgerPostingService::class);

        $credit = $service->postManualAdjustment(
            $merchant,
            '10000000000000000000',
            'credit',
            'Opening balance correction',
            'opening-credit-1',
            $admin,
        );
        $retry = $service->postManualAdjustment(
            $merchant,
            '10000000000000000000',
            'credit',
            'Opening balance correction',
            'opening-credit-1',
            $admin,
        );
        $debit = $service->postManualAdjustment(
            $merchant,
            '2000000000000000000',
            'debit',
            'Correction after review',
            'review-debit-1',
            $admin,
        );
        $balances = app(LedgerBalanceService::class)->forMerchant($merchant);

        $this->assertSame($credit->id, $retry->id);
        $this->assertSame('manual_adjustment', $credit->entry_type);
        $this->assertSame('manual_adjustment', $debit->entry_type);
        $this->assertSame('8', $balances[0]['available']);
        $this->assertSame('0', $balances[0]['total_deposits']);
        $this->assertDatabaseCount('ledger_journal_entries', 2);
        $this->assertDatabaseCount('ledger_postings', 4);
        $this->assertDatabaseCount('financial_audit_logs', 2);
        $this->assertBalanced(LedgerJournalEntry::query()->with('postings')->get());

        try {
            $service->postManualAdjustment(
                $merchant,
                '10000000000000000000',
                'debit',
                'Different operation',
                'opening-credit-1',
                $admin,
            );
            $this->fail('An idempotency token cannot be reused with changed operation details.');
        } catch (\LogicException) {
            $this->assertDatabaseCount('ledger_journal_entries', 2);
            $this->assertDatabaseCount('financial_audit_logs', 2);
        }
    }

    public function test_refund_is_an_admin_only_balanced_entry(): void
    {
        $merchant = $this->merchant('Refund Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        $credit = app(DepositCreditService::class)->credit($deposit->id);
        $admin = User::factory()->create(['is_admin' => true]);
        $refundService = app(LedgerPostingService::class);

        $refund = $refundService->postDepositRefund($deposit, $credit, 'Customer refund approved', $admin);
        $retry = $refundService->postDepositRefund($deposit, $credit, 'Customer refund approved', $admin);
        $balances = app(LedgerBalanceService::class)->forMerchant($merchant);

        $this->assertSame($refund->id, $retry->id);
        $this->assertSame('refund_debit', $refund->entry_type);
        $this->assertSame('0', $balances[0]['available']);
        $this->assertSame('10', $balances[0]['total_deposits']);
        $this->assertDatabaseCount('ledger_journal_entries', 2);
        $this->assertDatabaseCount('ledger_postings', 4);
        $this->assertDatabaseCount('financial_audit_logs', 2);
        $this->assertBalanced(LedgerJournalEntry::query()->with('postings')->get());

        $this->expectException(\LogicException::class);
        $refundService->postDepositRefund(
            $deposit,
            $credit,
            'Unprivileged refund request',
            User::factory()->create(['is_admin' => false]),
        );
    }

    public function test_refund_fails_without_sufficient_available_balance(): void
    {
        $merchant = $this->merchant('Insufficient Refund Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        $credit = app(DepositCreditService::class)->credit($deposit->id);
        $admin = User::factory()->create(['is_admin' => true]);
        $postingService = app(LedgerPostingService::class);
        $postingService->postManualAdjustment(
            $merchant,
            '8000000000000000000',
            'debit',
            'Reserved for another obligation',
            'reserve-available-1',
            $admin,
        );

        try {
            $postingService->postDepositRefund($deposit, $credit, 'Refund exceeds remaining balance', $admin);
            $this->fail('A refund must not overdraw the available balance.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('exceeds the merchant available balance', $exception->getMessage());
            $this->assertDatabaseCount('ledger_journal_entries', 2);
            $this->assertDatabaseMissing('ledger_journal_entries', ['entry_type' => 'refund_debit']);
        }
    }

    public function test_wrong_merchant_wallet_is_rejected_without_posting(): void
    {
        $merchant = $this->merchant('Expected Merchant');
        $otherMerchant = $this->merchant('Wallet Owner');
        $deposit = $this->deposit($merchant, walletOwner: $otherMerchant);
        $this->fakeRpc([$deposit]);

        $this->expectException(DepositCreditException::class);
        $this->expectExceptionMessage('recipient wallet does not belong');

        try {
            app(DepositCreditService::class)->credit($deposit->id);
        } finally {
            $this->assertDatabaseCount('ledger_journal_entries', 0);
            $this->assertDatabaseCount('ledger_postings', 0);
        }
    }

    public function test_wrong_token_contract_is_rejected_without_posting(): void
    {
        $merchant = $this->merchant('Wrong Token Merchant');
        $deposit = $this->deposit($merchant, tokenContract: $this->address('d'));
        Http::fake();

        $this->expectException(DepositCreditException::class);
        $this->expectExceptionMessage('does not match the configured');

        try {
            app(DepositCreditService::class)->credit($deposit->id);
        } finally {
            $this->assertDatabaseCount('ledger_journal_entries', 0);
            Http::assertNothingSent();
        }
    }

    public function test_failed_receipt_is_not_credited(): void
    {
        $merchant = $this->merchant('Failed Receipt Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit], receipts: [
            $deposit->transaction_hash => $this->receipt($deposit, '0x0'),
        ]);

        $this->expectException(DepositReceiptMismatchException::class);

        try {
            app(DepositCreditService::class)->credit($deposit->id);
        } finally {
            $this->assertDatabaseCount('ledger_journal_entries', 0);
            $this->assertDatabaseCount('deposit_ledger_references', 0);
        }
    }

    public function test_posting_failure_rolls_back_entry_postings_and_new_accounts(): void
    {
        $merchant = $this->merchant('Rollback Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        LedgerAccount::query()->create([
            'account_key' => 'merchant:'.$merchant->id.':97:'.$this->address('c').':18:available',
            'merchant_id' => $merchant->id,
            'chain_id' => 97,
            'token_contract' => $this->address('c'),
            'token_decimals' => 18,
            'bucket' => 'available',
            'normal_side' => 'credit',
            'balance_atomic' => 'not-an-integer',
        ]);

        try {
            app(DepositCreditService::class)->credit($deposit->id);
            $this->fail('Invalid account balance should abort the entire journal transaction.');
        } catch (NumberFormatException) {
            $this->assertDatabaseCount('ledger_journal_entries', 0);
            $this->assertDatabaseCount('ledger_postings', 0);
            $this->assertDatabaseCount('deposit_ledger_references', 0);
            $this->assertDatabaseCount('financial_audit_logs', 0);
            $this->assertDatabaseCount('ledger_accounts', 1);
        }
    }

    public function test_merchant_pages_show_only_the_authenticated_merchants_ledger(): void
    {
        $firstMerchant = $this->merchant('First Ledger Merchant');
        $secondMerchant = $this->merchant('Second Ledger Merchant');
        $firstDeposit = $this->deposit($firstMerchant, hashCharacter: '1');
        $secondDeposit = $this->deposit($secondMerchant, amountAtomic: '22000000000000000000', hashCharacter: '2');
        $this->fakeRpc([$firstDeposit, $secondDeposit]);

        $service = app(DepositCreditService::class);
        $service->credit($firstDeposit->id);
        $service->credit($secondDeposit->id);
        $user = MerchantUser::query()->create([
            'merchant_id' => $firstMerchant->id,
            'name' => 'First Merchant Login',
            'email' => 'first-ledger@example.test',
            'password' => 'A secure merchant password 123!',
        ]);

        $this->actingAs($user, 'merchant')
            ->get(route('merchant.dashboard'))
            ->assertOk()
            ->assertSee($firstMerchant->name)
            ->assertSee($firstDeposit->transaction_hash)
            ->assertSee('10')
            ->assertDontSee($secondDeposit->transaction_hash);

        $this->assertSame('10', app(LedgerBalanceService::class)->forMerchant($firstMerchant)[0]['available']);

        $this->get(route('merchant.transactions'))
            ->assertOk()
            ->assertSee($firstDeposit->transaction_hash)
            ->assertDontSee($secondDeposit->transaction_hash);
    }

    public function test_reconciliation_compensates_a_credit_when_its_receipt_disappears(): void
    {
        $merchant = $this->merchant('Reorg Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        app(DepositCreditService::class)->credit($deposit->id);

        $this->rpcReceipts[strtolower($deposit->transaction_hash)] = null;
        $result = app(DepositReconciliationService::class)->reconcileConfirmed();
        $balances = app(LedgerBalanceService::class)->forMerchant($merchant);

        $this->assertSame(['checked' => 1, 'reversed' => 1, 'updated' => 0], $result);
        $this->assertDatabaseHas('deposits', [
            'id' => $deposit->id,
            'status' => Deposit::STATUS_FAILED,
        ]);
        $this->assertNotNull(DepositLedgerReference::query()->firstOrFail()->reversed_at);
        $this->assertDatabaseCount('ledger_journal_entries', 2);
        $this->assertDatabaseCount('ledger_postings', 4);
        $this->assertSame('0', $balances[0]['available']);
        $this->assertSame('0', $balances[0]['total_deposits']);
        $this->assertDatabaseCount('financial_audit_logs', 2);
        $this->assertBalanced(LedgerJournalEntry::query()->with('postings')->get());
    }

    public function test_journal_models_reject_updates_and_deletes(): void
    {
        $merchant = $this->merchant('Immutable Ledger Merchant');
        $deposit = $this->deposit($merchant);
        $this->fakeRpc([$deposit]);
        $entry = app(DepositCreditService::class)->credit($deposit->id);
        $posting = $entry->postings()->firstOrFail();

        try {
            $posting->amount_atomic = '1';
            $posting->save();
            $this->fail('Posted journal postings must not be editable.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('ledger_postings', [
                'id' => $posting->id,
                'amount_atomic' => '10000000000000000000',
            ]);
        }

        $this->expectException(\LogicException::class);
        $entry->delete();
    }

    private function merchant(string $name): Merchant
    {
        return Merchant::query()->create(['name' => $name, 'status' => 'active']);
    }

    private function deposit(
        Merchant $merchant,
        string $amountAtomic = '10000000000000000000',
        string $hashCharacter = '1',
        ?Merchant $walletOwner = null,
        ?string $tokenContract = null,
    ): Deposit {
        $walletOwner ??= $merchant;
        $address = $this->address($hashCharacter === '1' ? 'b' : 'e');
        $wallet = \App\Models\Wallet::query()->create([
            'merchant_id' => $walletOwner->id,
            'owner_type' => 'customer',
            'owner_reference' => 'ledger-customer-'.$hashCharacter,
            'address' => $address,
            'source' => 'manual',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]);
        $contract = $tokenContract ?? $this->address('c');
        $transactionHash = $this->hash($hashCharacter);
        $rawAmount = '0x'.str_pad(BigInteger::of($amountAtomic)->toBase(16), 64, '0', STR_PAD_LEFT);
        $log = [
            'address' => $contract,
            'topics' => [
                TransferLogDecoder::TRANSFER_TOPIC,
                $this->indexedAddress($this->address('a')),
                $this->indexedAddress($address),
            ],
            'data' => $rawAmount,
            'blockNumber' => '0x64',
            'transactionHash' => $transactionHash,
            'logIndex' => '0x0',
            'removed' => false,
        ];

        return Deposit::query()->create([
            'chain_id' => 97,
            'token_contract' => $contract,
            'transaction_hash' => $transactionHash,
            'log_index' => 0,
            'wallet_id' => $wallet->id,
            'merchant_id' => $merchant->id,
            'sender_address' => $this->address('a'),
            'recipient_address' => $address,
            'amount_raw' => $rawAmount,
            'token_decimals' => 18,
            'block_number' => 100,
            'confirmations' => 12,
            'status' => Deposit::STATUS_CONFIRMED,
            'raw_metadata' => [
                'log' => $log,
                'receipt' => [
                    'transactionHash' => $transactionHash,
                    'blockHash' => $this->hash('f'),
                    'blockNumber' => '0x64',
                    'status' => '0x1',
                ],
            ],
        ]);
    }

    private function receipt(Deposit $deposit, string $status = '0x1'): array
    {
        return [
            'transactionHash' => $deposit->transaction_hash,
            'blockNumber' => '0x64',
            'blockHash' => $this->hash('f'),
            'status' => $status,
            'logs' => $status === '0x1' ? [$deposit->raw_metadata['log']] : [],
        ];
    }

    private function fakeRpc(array $deposits, array $logs = [], array $receipts = []): void
    {
        $this->rpcReceipts = $receipts;

        foreach ($deposits as $deposit) {
            $transactionHash = strtolower($deposit->transaction_hash);
            if (! array_key_exists($transactionHash, $this->rpcReceipts)) {
                $this->rpcReceipts[$transactionHash] = $this->receipt($deposit);
            }
        }

        Http::fake(function (Request $request) use ($logs) {
            $data = $request->data();
            $method = $data['method'];
            $result = match ($method) {
                'eth_chainId' => '0x61',
                'eth_blockNumber' => '0x64',
                'eth_call' => '0x'.str_pad('12', 64, '0', STR_PAD_LEFT),
                'eth_getLogs' => array_values(array_filter($logs, function (array $log) use ($data): bool {
                    $filter = $data['params'][0];
                    $contractMatches = strtolower($log['address']) === strtolower($filter['address']);
                    $block = hexdec(substr($log['blockNumber'], 2));
                    $from = hexdec(substr($filter['fromBlock'], 2));
                    $to = hexdec(substr($filter['toBlock'], 2));

                    return $contractMatches && $block >= $from && $block <= $to;
                })),
                'eth_getTransactionReceipt' => $this->rpcReceipts[strtolower($data['params'][0])] ?? null,
                'eth_getBlockByNumber' => [
                    'number' => $data['params'][0],
                    'hash' => $this->hash('f'),
                ],
                default => null,
            };

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $data['id'],
                'result' => $result,
            ]);
        });
    }

    private function assertBalanced(LedgerJournalEntry|\Illuminate\Support\Collection $entries): void
    {
        if ($entries instanceof LedgerJournalEntry) {
            $entries = collect([$entries->loadMissing('postings')]);
        }

        foreach ($entries as $entry) {
            $debits = BigInteger::zero();
            $credits = BigInteger::zero();

            foreach ($entry->postings as $posting) {
                if ($posting->side === 'debit') {
                    $debits = $debits->plus($posting->amount_atomic);
                } else {
                    $credits = $credits->plus($posting->amount_atomic);
                }
            }

            $this->assertSame(0, $debits->compareTo($credits));
        }
    }

    private function address(string $character): string
    {
        return BscAddress::normalize('0x'.str_repeat($character, 40));
    }

    private function indexedAddress(string $address): string
    {
        return '0x'.str_repeat('0', 24).substr($address, 2);
    }

    private function hash(string $character): string
    {
        return '0x'.str_repeat($character, 64);
    }
}
