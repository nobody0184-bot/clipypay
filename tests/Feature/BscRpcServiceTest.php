<?php

namespace Tests\Feature;

use App\Services\Blockchain\BscRpcException;
use App\Services\Blockchain\BscRpcService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BscRpcServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.bsc.network' => 'testnet',
            'services.bsc.rpc_url' => 'https://bsc-testnet-dataseed.bnbchain.org',
            'services.bsc.chain_id' => 97,
            'services.bsc.native_currency' => 'tBNB',
            'services.bsc.timeout' => 5,
            'services.bsc.connect_timeout' => 3,
        ]);
    }

    public function test_connection_verifies_chain_id_and_retrieves_latest_block(): void
    {
        $this->fakeRpcResults([
            'eth_chainId' => '0x61',
            'eth_blockNumber' => '0x1234',
        ]);

        $status = app(BscRpcService::class)->getNetworkStatus();

        $this->assertSame('BSC Testnet', $status['network_name']);
        $this->assertSame(97, $status['chain_id']);
        $this->assertSame(4660, $status['latest_block']);
        $this->assertSame('tBNB', $status['native_currency']);
        $this->assertIsInt($status['response_time_ms']);
        Http::assertSentCount(2);
    }

    public function test_chain_id_and_block_number_are_available_individually(): void
    {
        $this->fakeRpcResults([
            'eth_chainId' => '0x61',
            'eth_blockNumber' => '0x100',
        ]);

        $service = app(BscRpcService::class);

        $this->assertSame(97, $service->getChainId());
        $this->assertSame(256, $service->getBlockNumber());
    }

    public function test_read_only_balance_transaction_and_receipt_methods_validate_results(): void
    {
        $hash = '0x'.str_repeat('a', 64);
        $balance = '0x'.str_repeat('f', 64);
        $this->fakeRpcResults([
            'eth_getBalance' => $balance,
            'eth_getTransactionByHash' => ['hash' => $hash, 'blockNumber' => '0x2'],
            'eth_getTransactionReceipt' => ['transactionHash' => $hash, 'status' => '0x1'],
        ]);

        $service = app(BscRpcService::class);

        $this->assertSame($balance, $service->getBalance('0x'.str_repeat('b', 40)));
        $this->assertSame($hash, $service->getTransactionByHash($hash)['hash']);
        $this->assertSame($hash, $service->getTransactionReceipt($hash)['transactionHash']);
    }

    public function test_erc20_decimals_are_read_with_eth_call(): void
    {
        $contractAddress = '0x'.str_repeat('c', 40);
        $this->fakeRpcResults([
            'eth_call' => '0x'.str_pad('12', 64, '0', STR_PAD_LEFT),
        ]);

        $this->assertSame(18, app(BscRpcService::class)->getErc20Decimals($contractAddress));
        Http::assertSent(fn (Request $request) => $request->data()['method'] === 'eth_call'
            && $request->data()['params'] === [[
                'to' => $contractAddress,
                'data' => '0x313ce567',
            ], 'latest']);
    }

    public function test_invalid_erc20_decimals_abi_result_is_rejected(): void
    {
        $this->fakeRpcResults(['eth_call' => '0x12']);

        $this->expectException(BscRpcException::class);
        $this->expectExceptionMessage('invalid ERC-20 decimals response');

        app(BscRpcService::class)->getErc20Decimals('0x'.str_repeat('c', 40));
    }

    public function test_connection_timeout_is_reported_as_rpc_failure(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out.');
        });

        try {
            app(BscRpcService::class)->getChainId();
            $this->fail('A failed RPC connection should throw.');
        } catch (BscRpcException $exception) {
            $this->assertSame('BSC RPC connection failed or timed out.', $exception->getMessage());
        }
    }

    public function test_invalid_json_rpc_response_is_rejected(): void
    {
        Http::fake(fn () => Http::response([
            'jsonrpc' => '2.0',
            'id' => 99,
            'result' => '0x61',
        ]));

        $this->expectException(BscRpcException::class);
        $this->expectExceptionMessage('invalid JSON-RPC response');

        app(BscRpcService::class)->getChainId();
    }

    public function test_wrong_network_is_rejected_before_block_query(): void
    {
        $this->fakeRpcResults(['eth_chainId' => '0x38']);

        try {
            app(BscRpcService::class)->getNetworkStatus();
            $this->fail('A response from the wrong chain should fail the health check.');
        } catch (BscRpcException $exception) {
            $this->assertSame('Wrong network: expected chain ID 97, received 56.', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_health_command_reports_a_successful_testnet_connection(): void
    {
        $this->fakeRpcResults([
            'eth_chainId' => '0x61',
            'eth_blockNumber' => '0x1234',
        ]);

        $this->artisan('blockchain:health')
            ->expectsOutput('Connection: Connected')
            ->expectsOutput('Chain ID: 97')
            ->expectsOutput('Latest block: 4660')
            ->assertExitCode(0);
    }

    public function test_health_command_fails_for_a_different_chain(): void
    {
        $this->fakeRpcResults(['eth_chainId' => '0x38']);

        $this->artisan('blockchain:health')
            ->expectsOutput('Connection: Failed')
            ->expectsOutput('Wrong network: expected chain ID 97, received 56.')
            ->assertExitCode(1);
    }

    private function fakeRpcResults(array $results): void
    {
        Http::fake(function (Request $request) use ($results) {
            $data = $request->data();

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $data['id'],
                'result' => $results[$data['method']] ?? null,
            ]);
        });
    }
}
