<?php

namespace App\Services\Blockchain;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class BscRpcService
{
    private int $requestId = 0;

    public function getChainId(?string $rpcUrl = null): int
    {
        return RpcQuantity::toInt($this->request('eth_chainId', [], $rpcUrl), 'eth_chainId');
    }

    public function getBlockNumber(?string $rpcUrl = null): int
    {
        return RpcQuantity::toInt($this->request('eth_blockNumber', [], $rpcUrl), 'eth_blockNumber');
    }

    public function getBlockByNumber(int $blockNumber, ?string $rpcUrl = null): ?array
    {
        if ($blockNumber < 0) {
            throw new BscRpcException('Invalid block number.');
        }

        $block = $this->request('eth_getBlockByNumber', ['0x'.dechex($blockNumber), false], $rpcUrl);

        if ($block === null) {
            return null;
        }

        if (
            ! is_array($block)
            || array_is_list($block)
            || RpcQuantity::toInt($block['number'] ?? null, 'block.number') !== $blockNumber
            || ! is_string($block['hash'] ?? null)
            || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $block['hash'])
        ) {
            throw new BscRpcException('BSC RPC returned an invalid block object.');
        }

        return $block;
    }

    public function getBalance(string $address): string
    {
        $this->assertAddress($address);

        return RpcQuantity::assert($this->request('eth_getBalance', [$address, 'latest']), 'eth_getBalance');
    }

    public function getErc20Decimals(string $contractAddress): int
    {
        $this->assertAddress($contractAddress);
        $result = $this->request('eth_call', [[
            'to' => strtolower($contractAddress),
            'data' => '0x313ce567',
        ], 'latest']);

        if (! is_string($result) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $result)) {
            throw new BscRpcException('BSC RPC returned an invalid ERC-20 decimals response.');
        }

        $decimalsHex = ltrim(substr($result, 2), '0');

        if (strlen($decimalsHex) > 2) {
            throw new BscRpcException('ERC-20 decimals response exceeds the uint8 range.');
        }

        return $decimalsHex === '' ? 0 : hexdec($decimalsHex);
    }

    public function getLogs(
        string $address,
        int $fromBlock,
        int $toBlock,
        array $topics = [],
        ?string $rpcUrl = null,
    ): array
    {
        $this->assertAddress($address);

        if ($fromBlock < 0 || $toBlock < $fromBlock) {
            throw new BscRpcException('Invalid eth_getLogs block range.');
        }

        foreach ($topics as $topic) {
            if ($topic !== null && (! is_string($topic) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $topic))) {
                throw new BscRpcException('Invalid eth_getLogs topic filter.');
            }
        }

        $filter = [
            'address' => strtolower($address),
            'fromBlock' => '0x'.dechex($fromBlock),
            'toBlock' => '0x'.dechex($toBlock),
        ];

        if ($topics !== []) {
            $filter['topics'] = $topics;
        }

        $logs = $this->request('eth_getLogs', [$filter], $rpcUrl);

        if (! is_array($logs) || ! array_is_list($logs)) {
            throw new BscRpcException('BSC RPC returned an invalid eth_getLogs result.');
        }

        foreach ($logs as $log) {
            if (! is_array($log) || array_is_list($log)) {
                throw new BscRpcException('BSC RPC returned an invalid log object.');
            }
        }

        return $logs;
    }

    public function getTransactionByHash(string $hash): ?array
    {
        $this->assertTransactionHash($hash);
        $transaction = $this->request('eth_getTransactionByHash', [$hash]);

        if ($transaction === null) {
            return null;
        }

        $this->assertTransactionObject($transaction, 'hash', $hash, 'eth_getTransactionByHash');

        return $transaction;
    }

    public function getTransactionReceipt(string $hash): ?array
    {
        $this->assertTransactionHash($hash);
        $receipt = $this->request('eth_getTransactionReceipt', [$hash]);

        if ($receipt === null) {
            return null;
        }

        $this->assertTransactionObject($receipt, 'transactionHash', $hash, 'eth_getTransactionReceipt');

        return $receipt;
    }

    public function getNetworkStatus(?string $rpcUrl = null): array
    {
        if (
            config('services.bsc.network') !== 'testnet'
            || (int) config('services.bsc.chain_id') !== 97
        ) {
            throw new BscRpcException('This integration requires BSC Testnet configuration with chain ID 97.');
        }

        $startedAt = microtime(true);
        $chainId = $this->getChainId($rpcUrl);
        $expectedChainId = (int) config('services.bsc.chain_id');

        if ($chainId !== $expectedChainId) {
            throw new BscRpcException("Wrong network: expected chain ID {$expectedChainId}, received {$chainId}.");
        }

        $blockNumber = $this->getBlockNumber($rpcUrl);

        return [
            'network_name' => 'BSC Testnet',
            'chain_id' => $chainId,
            'latest_block' => $blockNumber,
            'native_currency' => config('services.bsc.native_currency'),
            'response_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ];
    }

    private function request(string $method, array $params = [], ?string $rpcUrl = null): mixed
    {
        $url = trim((string) ($rpcUrl ?? config('services.bsc.rpc_url')));

        if ($url === '') {
            throw new BscRpcException('BSC RPC URL is not configured.');
        }

        $id = ++$this->requestId;

        try {
            $response = Http::acceptJson()
                ->connectTimeout((float) config('services.bsc.connect_timeout'))
                ->timeout((float) config('services.bsc.timeout'))
                ->post($url, [
                    'jsonrpc' => '2.0',
                    'method' => $method,
                    'params' => $params,
                    'id' => $id,
                ]);
        } catch (ConnectionException $exception) {
            throw new BscRpcException('BSC RPC connection failed or timed out.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new BscRpcException("BSC RPC returned HTTP {$response->status()}.");
        }

        $payload = $response->json();

        if (
            ! is_array($payload)
            || array_is_list($payload)
            || ($payload['jsonrpc'] ?? null) !== '2.0'
            || ($payload['id'] ?? null) !== $id
        ) {
            throw new BscRpcException('BSC RPC returned an invalid JSON-RPC response.');
        }

        if (array_key_exists('error', $payload)) {
            $error = $payload['error'];

            if (
                ! is_array($error)
                || ! is_int($error['code'] ?? null)
                || ! is_string($error['message'] ?? null)
            ) {
                throw new BscRpcException('BSC RPC returned an invalid error response.');
            }

            throw new BscRpcException(
                'BSC RPC error '.$error['code'].': '.substr($error['message'], 0, 240),
                rpcCode: $error['code'],
            );
        }

        if (! array_key_exists('result', $payload)) {
            throw new BscRpcException('BSC RPC response is missing its result.');
        }

        return $payload['result'];
    }

    private function assertAddress(string $address): void
    {
        if (! preg_match('/^0x[a-fA-F0-9]{40}$/', $address)) {
            throw new BscRpcException('A valid EVM address is required.');
        }
    }

    private function assertTransactionHash(string $hash): void
    {
        if (! preg_match('/^0x[a-fA-F0-9]{64}$/', $hash)) {
            throw new BscRpcException('A valid transaction hash is required.');
        }
    }

    private function assertTransactionObject(mixed $value, string $hashField, string $hash, string $method): void
    {
        if (
            ! is_array($value)
            || array_is_list($value)
            || ! is_string($value[$hashField] ?? null)
            || strtolower($value[$hashField]) !== strtolower($hash)
        ) {
            throw new BscRpcException("BSC RPC returned an invalid transaction object for {$method}.");
        }
    }
}
