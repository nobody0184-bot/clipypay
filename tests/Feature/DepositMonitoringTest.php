<?php

namespace Tests\Feature;

use App\Models\BlockchainScanCursor;
use App\Models\Deposit;
use App\Models\Merchant;
use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\BscUsdtDepositScanner;
use App\Services\Blockchain\DecodedTransfer;
use App\Services\Blockchain\DepositScanException;
use App\Services\Blockchain\TransferLogDecoder;
use App\Services\Blockchain\TokenAmountFormatter;
use App\Services\Wallets\WatchOnlyWalletRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DepositMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_log_decoder_extracts_indexed_addresses_and_raw_amount(): void
    {
        $event = app(TransferLogDecoder::class)->decode($this->transferLog());

        $this->assertInstanceOf(DecodedTransfer::class, $event);
        $this->assertSame($this->address('c'), $event->contractAddress);
        $this->assertSame($this->address('a'), $event->senderAddress);
        $this->assertSame($this->address('b'), $event->recipientAddress);
        $this->assertSame('0x'.str_pad('64', 64, '0', STR_PAD_LEFT), $event->amountRaw);
        $this->assertSame($this->hash('1'), $event->transactionHash);
        $this->assertSame(100, $event->blockNumber);
        $this->assertSame(0, $event->logIndex);
    }

    public function test_scanner_matches_manual_wallet_and_confirms_after_required_blocks(): void
    {
        $this->configureScanner(confirmations: 2);
        $log = $this->transferLog();
        $receipt = $this->receipt($log);
        $latestBlock = 100;
        $this->fakeRpc([$log], [$this->hash('1') => $receipt], $latestBlock);

        $merchant = Merchant::create(['name' => 'Manual Watch Merchant', 'status' => 'active']);
        $wallet = app(WatchOnlyWalletRegistrar::class)->register(
            $merchant,
            $this->address('b'),
            'customer',
            'external-customer-42',
        );
        $scanner = app(BscUsdtDepositScanner::class);

        $firstScan = $scanner->scan();
        $deposit = Deposit::query()->sole();

        $this->assertSame(1, $firstScan['created']);
        $this->assertSame(1, $deposit->confirmations);
        $this->assertSame(Deposit::STATUS_PENDING, $deposit->status);
        $this->assertSame($wallet->id, $deposit->wallet_id);
        $this->assertSame($merchant->id, $deposit->merchant_id);
        $this->assertSame($this->transferLog()['data'], $deposit->amount_raw);
        $this->assertSame(18, $deposit->token_decimals);

        $latestBlock = 101;
        $secondScan = $scanner->scan();
        $deposit->refresh();

        $this->assertSame(1, $secondScan['updated']);
        $this->assertSame(2, $deposit->confirmations);
        $this->assertSame(Deposit::STATUS_CONFIRMED, $deposit->status);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_unregistered_recipient_is_recorded_as_unmatched(): void
    {
        $this->configureScanner(confirmations: 1);
        $log = $this->transferLog();
        $latestBlock = 100;
        $this->fakeRpc([$log], [$this->hash('1') => $this->receipt($log)], $latestBlock);

        app(BscUsdtDepositScanner::class)->scan();

        $deposit = Deposit::query()->sole();

        $this->assertSame(Deposit::STATUS_UNMATCHED, $deposit->status);
        $this->assertNull($deposit->wallet_id);
        $this->assertNull($deposit->merchant_id);
    }

    public function test_failed_transaction_receipt_is_marked_failed(): void
    {
        $this->configureScanner();
        $log = $this->transferLog();
        $latestBlock = 100;
        $this->fakeRpc([$log], [$this->hash('1') => $this->receipt($log, '0x0')], $latestBlock);

        app(BscUsdtDepositScanner::class)->scan();

        $this->assertSame(Deposit::STATUS_FAILED, Deposit::query()->sole()->status);
    }

    public function test_reprocessing_same_log_updates_existing_deposit_instead_of_duplicating(): void
    {
        $this->configureScanner(confirmations: 1);
        $merchant = Merchant::create(['name' => 'Duplicate Test Merchant', 'status' => 'active']);
        app(WatchOnlyWalletRegistrar::class)->register(
            $merchant,
            $this->address('b'),
            'customer',
            'duplicate-test-customer',
        );
        $log = $this->transferLog();
        $latestBlock = 100;
        $this->fakeRpc([$log], [$this->hash('1') => $this->receipt($log)], $latestBlock);
        $scanner = app(BscUsdtDepositScanner::class);

        $this->assertSame(1, $scanner->scan()['created']);
        BlockchainScanCursor::query()->sole()->update(['next_block' => 100]);

        $this->assertSame(1, $scanner->scan()['updated']);
        $this->assertDatabaseCount('deposits', 1);
    }

    public function test_invalid_or_unconfigured_token_contract_fails_before_rpc_request(): void
    {
        $this->configureScanner();
        config(['services.bsc.usdt_contract_address' => '']);
        Http::fake();

        try {
            app(BscUsdtDepositScanner::class)->scan();
            $this->fail('A missing token contract must disable scanning.');
        } catch (DepositScanException $exception) {
            $this->assertStringContainsString('BSC_USDT_CONTRACT_ADDRESS', $exception->getMessage());
        }

        Http::assertNothingSent();

        config(['services.bsc.usdt_contract_address' => '0xnot-an-address']);

        $this->expectException(DepositScanException::class);
        app(BscUsdtDepositScanner::class)->scan();
    }

    public function test_scanner_rejects_logs_from_a_different_token_contract(): void
    {
        $this->configureScanner();
        $log = $this->transferLog();
        $log['address'] = $this->address('d');
        $latestBlock = 100;
        $this->fakeRpc([$log], [$this->hash('1') => $this->receipt($log)], $latestBlock);

        $this->expectException(DepositScanException::class);
        $this->expectExceptionMessage('unexpected token contract');

        app(BscUsdtDepositScanner::class)->scan();
    }

    public function test_scanner_rejects_environment_decimals_that_do_not_match_contract(): void
    {
        $this->configureScanner();
        config(['services.bsc.usdt_decimals' => 6]);
        $latestBlock = 100;
        $logRequests = 0;
        Http::fake(function (Request $request) use (&$latestBlock, &$logRequests) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x'.dechex($latestBlock));
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $logRequests++;
            }

            return $this->rpcResponse($data['id'], []);
        });

        try {
            app(BscUsdtDepositScanner::class)->scan();
            $this->fail('A decimals mismatch must stop scanning.');
        } catch (DepositScanException $exception) {
            $this->assertStringContainsString('configured as 6, but the token contract reports 18', $exception->getMessage());
        }

        $this->assertSame(0, $logRequests);
        $this->assertDatabaseCount('blockchain_scan_cursors', 0);
    }

    public function test_rpc_failures_are_retried_without_advancing_the_scan_cursor(): void
    {
        $this->configureScanner(retries: 2);
        $latestBlock = 100;
        $logRequests = 0;
        Http::fake(function (Request $request) use (&$logRequests, &$latestBlock) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x'.dechex($latestBlock));
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $logRequests++;

                return Http::response(['error' => 'RPC unavailable'], 503);
            }

            return $this->rpcResponse($data['id'], null);
        });

        try {
            app(BscUsdtDepositScanner::class)->scan();
            $this->fail('An unavailable log RPC must fail the scan.');
        } catch (BscRpcException $exception) {
            $this->assertStringContainsString('HTTP 503', $exception->getMessage());
        }

        $this->assertSame(2, $logRequests);
        $this->assertSame(100, BlockchainScanCursor::query()->sole()->next_block);
        $this->assertDatabaseCount('deposits', 0);
    }

    public function test_block_range_is_limited_by_configured_batch_size(): void
    {
        $this->configureScanner(batchSize: 2);
        $latestBlock = 105;
        $ranges = [];
        Http::fake(function (Request $request) use (&$latestBlock, &$ranges) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x'.dechex($latestBlock));
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $ranges[] = $data['params'][0];

                return $this->rpcResponse($data['id'], []);
            }

            return $this->rpcResponse($data['id'], null);
        });

        $scanner = app(BscUsdtDepositScanner::class);
        $scanner->scan();
        $scanner->scan();

        $this->assertSame('0x64', $ranges[0]['fromBlock']);
        $this->assertSame('0x65', $ranges[0]['toBlock']);
        $this->assertSame('0x66', $ranges[1]['fromBlock']);
        $this->assertSame('0x67', $ranges[1]['toBlock']);
        $this->assertSame($this->address('c'), $ranges[0]['address']);
        $this->assertSame([TransferLogDecoder::TRANSFER_TOPIC], $ranges[0]['topics']);
    }

    public function test_eth_get_logs_limit_splits_range_and_commits_only_after_each_chunk_succeeds(): void
    {
        $this->configureScanner(batchSize: 2);
        $latestBlock = 101;
        $ranges = [];
        Http::fake(function (Request $request) use (&$latestBlock, &$ranges) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x'.dechex($latestBlock));
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $filter = $data['params'][0];
                $fromBlock = hexdec(substr($filter['fromBlock'], 2));
                $toBlock = hexdec(substr($filter['toBlock'], 2));
                $ranges[] = [$fromBlock, $toBlock];

                if ($fromBlock !== $toBlock) {
                    return Http::response([
                        'jsonrpc' => '2.0',
                        'id' => $data['id'],
                        'error' => ['code' => -32005, 'message' => 'limit exceeded'],
                    ]);
                }

                return $this->rpcResponse($data['id'], []);
            }

            return $this->rpcResponse($data['id'], null);
        });

        $result = app(BscUsdtDepositScanner::class)->scan();

        $this->assertSame([[100, 101], [100, 100], [101, 101]], $ranges);
        $this->assertSame(2, $result['to_block'] - $result['from_block'] + 1);
        $this->assertSame(102, BlockchainScanCursor::query()->sole()->next_block);
        $this->assertSame(101, BlockchainScanCursor::query()->sole()->last_scanned_block);
    }

    public function test_single_block_limit_failure_does_not_advance_cursor_or_retry_same_request(): void
    {
        $this->configureScanner(batchSize: 1, retries: 3);
        $logRequests = 0;
        Http::fake(function (Request $request) use (&$logRequests) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x64');
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $logRequests++;

                return Http::response([
                    'jsonrpc' => '2.0',
                    'id' => $data['id'],
                    'error' => ['code' => -32005, 'message' => 'limit exceeded'],
                ]);
            }

            return $this->rpcResponse($data['id'], null);
        });

        try {
            app(BscUsdtDepositScanner::class)->scan();
            $this->fail('A single-block log limit must stop the scan.');
        } catch (DepositScanException $exception) {
            $this->assertStringContainsString('single-block eth_getLogs', $exception->getMessage());
        }

        $cursor = BlockchainScanCursor::query()->sole();
        $this->assertSame(100, $cursor->next_block);
        $this->assertNull($cursor->last_scanned_block);
        $this->assertNull($cursor->last_scanned_at);
        $this->assertSame(1, $logRequests);
        $this->assertDatabaseCount('deposits', 0);
    }

    public function test_dedicated_log_rpc_is_chain_checked_and_used_for_logs(): void
    {
        $this->configureScanner();
        config(['services.bsc.logs_rpc_url' => 'https://logs-rpc.example']);
        $logRpcUrl = null;
        Http::fake(function (Request $request) use (&$logRpcUrl) {
            $data = $request->data();

            if ($data['method'] === 'eth_getLogs') {
                $logRpcUrl = $request->url();

                return $this->rpcResponse($data['id'], []);
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse(
                    $data['id'],
                    $request->url() === 'https://logs-rpc.example' ? '0x64' : '0x65',
                );
            }

            return $this->rpcResponse($data['id'], '0x61');
        });

        $result = app(BscUsdtDepositScanner::class)->scan();

        $this->assertSame('https://logs-rpc.example', $logRpcUrl);
        $this->assertSame(100, $result['latest_block']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://logs-rpc.example'
            && $request->data()['method'] === 'eth_chainId');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://logs-rpc.example'
            && $request->data()['method'] === 'eth_blockNumber');
    }

    public function test_dedicated_log_rpc_wrong_chain_fails_before_cursor_creation(): void
    {
        $this->configureScanner();
        config(['services.bsc.logs_rpc_url' => 'https://wrong-chain.example']);
        $logRequests = 0;
        Http::fake(function (Request $request) use (&$logRequests) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse(
                    $data['id'],
                    $request->url() === 'https://wrong-chain.example' ? '0x38' : '0x61',
                );
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x64');
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $logRequests++;
            }

            return $this->rpcResponse($data['id'], null);
        });

        try {
            app(BscUsdtDepositScanner::class)->scan();
            $this->fail('A dedicated log endpoint on the wrong network must be rejected.');
        } catch (BscRpcException $exception) {
            $this->assertSame(
                'Wrong network: expected chain ID 97, received 56.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, $logRequests);
        $this->assertDatabaseCount('blockchain_scan_cursors', 0);
    }

    public function test_scan_command_exits_with_failure_when_contract_is_unconfigured(): void
    {
        config(['services.bsc.usdt_contract_address' => null]);

        $this->artisan('blockchain:scan-deposits')
            ->expectsOutputToContain('BSC_USDT_CONTRACT_ADDRESS')
            ->assertExitCode(1);
    }

    public function test_deposit_monitoring_page_discloses_unconfigured_contract(): void
    {
        config(['services.bsc.usdt_contract_address' => null]);

        $admin = \App\Models\User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin, 'admin')->get('/deposits')
            ->assertOk()
            ->assertSee('Monitoring is disabled.')
            ->assertSee('BSC_USDT_CONTRACT_ADDRESS')
            ->assertSee('BSC_USDT_DECIMALS')
            ->assertSee('Pending')
            ->assertSee('Unmatched');
    }

    public function test_token_amount_formatter_uses_configured_decimals_without_float_rounding(): void
    {
        $raw = '0x'.str_pad(dechex(1_234_567_890_123_456_789), 64, '0', STR_PAD_LEFT);
        $formatter = app(TokenAmountFormatter::class);

        $this->assertSame('1.234567890123456789', $formatter->format($raw, 18));
        $this->assertSame('1234567890123456789', $formatter->format($raw, 0));
    }

    private function configureScanner(
        int $confirmations = 12,
        int $batchSize = 10,
        int $retries = 2,
    ): void {
        config([
            'services.bsc.network' => 'testnet',
            'services.bsc.chain_id' => 97,
            'services.bsc.rpc_url' => 'https://bsc-testnet-dataseed.bnbchain.org',
            'services.bsc.logs_rpc_url' => null,
            'services.bsc.usdt_contract_address' => $this->address('c'),
            'services.bsc.usdt_decimals' => 18,
            'services.bsc.confirmations_required' => $confirmations,
            'services.bsc.scan_batch_size' => $batchSize,
            'services.bsc.scan_start_block' => 100,
            'services.bsc.scan_retries' => $retries,
            'services.bsc.scan_retry_delay_ms' => 0,
            'services.bsc.pending_refresh_batch_size' => 10,
            'services.bsc.timeout' => 5,
            'services.bsc.connect_timeout' => 3,
        ]);
    }

    private function fakeRpc(array $logs, array $receipts, int &$latestBlock): void
    {
        Http::fake(function (Request $request) use ($logs, $receipts, &$latestBlock) {
            $data = $request->data();

            if ($data['method'] === 'eth_chainId') {
                return $this->rpcResponse($data['id'], '0x61');
            }

            if ($data['method'] === 'eth_blockNumber') {
                return $this->rpcResponse($data['id'], '0x'.dechex($latestBlock));
            }

            if ($data['method'] === 'eth_call') {
                return $this->rpcResponse($data['id'], '0x'.str_pad('12', 64, '0', STR_PAD_LEFT));
            }

            if ($data['method'] === 'eth_getLogs') {
                $filter = $data['params'][0];
                $fromBlock = hexdec(substr($filter['fromBlock'], 2));
                $toBlock = hexdec(substr($filter['toBlock'], 2));
                $rangeLogs = array_values(array_filter($logs, function (array $log) use ($fromBlock, $toBlock) {
                    $block = hexdec(substr($log['blockNumber'], 2));

                    return $block >= $fromBlock && $block <= $toBlock;
                }));

                return $this->rpcResponse($data['id'], $rangeLogs);
            }

            if ($data['method'] === 'eth_getTransactionReceipt') {
                $hash = strtolower($data['params'][0]);

                return $this->rpcResponse($data['id'], $receipts[$hash] ?? null);
            }

            if ($data['method'] === 'eth_getBlockByNumber') {
                return $this->rpcResponse($data['id'], [
                    'number' => $data['params'][0],
                    'hash' => $this->hash('f'),
                ]);
            }

            return Http::response(['jsonrpc' => '2.0', 'id' => $data['id'], 'error' => ['message' => 'Unexpected method']], 400);
        });
    }

    private function transferLog(
        int $blockNumber = 100,
        int $logIndex = 0,
        ?string $transactionHash = null,
        ?string $recipient = null,
    ): array {
        return [
            'address' => $this->address('c'),
            'topics' => [
                TransferLogDecoder::TRANSFER_TOPIC,
                $this->indexedAddress($this->address('a')),
                $this->indexedAddress($recipient ?? $this->address('b')),
            ],
            'data' => '0x'.str_pad('64', 64, '0', STR_PAD_LEFT),
            'blockNumber' => '0x'.dechex($blockNumber),
            'transactionHash' => $transactionHash ?? $this->hash('1'),
            'logIndex' => '0x'.dechex($logIndex),
            'removed' => false,
        ];
    }

    private function receipt(array $log, string $status = '0x1'): array
    {
        return [
            'transactionHash' => $log['transactionHash'],
            'blockNumber' => $log['blockNumber'],
            'blockHash' => $this->hash('f'),
            'status' => $status,
            'gasUsed' => '0x5208',
            'logs' => $status === '0x1' ? [$log] : [],
        ];
    }

    private function rpcResponse(int $id, mixed $result)
    {
        return Http::response([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ]);
    }

    private function address(string $character): string
    {
        return '0x'.str_repeat($character, 40);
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
