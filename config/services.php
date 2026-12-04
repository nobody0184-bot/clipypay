<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'bsc' => [
        'network' => env('BSC_NETWORK', 'testnet'),
        'rpc_url' => env('BSC_RPC_URL'),
        'logs_rpc_url' => env('BSC_LOGS_RPC_URL') ?: null,
        'chain_id' => (int) env('BSC_CHAIN_ID', 97),
        'explorer_url' => env('BSC_EXPLORER_URL'),
        'native_currency' => env('BSC_NATIVE_CURRENCY', 'tBNB'),
        'timeout' => (float) env('BSC_RPC_TIMEOUT', 5),
        'connect_timeout' => (float) env('BSC_RPC_CONNECT_TIMEOUT', 3),
        'usdt_contract_address' => env('BSC_USDT_CONTRACT_ADDRESS'),
        'usdt_decimals' => (int) env('BSC_USDT_DECIMALS', 18),
        'confirmations_required' => (int) env('BSC_CONFIRMATIONS_REQUIRED', 12),
        'scan_batch_size' => (int) env('BSC_SCAN_BATCH_SIZE', 500),
        'scan_start_block' => env('BSC_SCAN_START_BLOCK') !== null && env('BSC_SCAN_START_BLOCK') !== ''
            ? (int) env('BSC_SCAN_START_BLOCK')
            : null,
        'scan_retries' => (int) env('BSC_SCAN_RETRIES', 3),
        'scan_retry_delay_ms' => (int) env('BSC_SCAN_RETRY_DELAY_MS', 250),
        'pending_refresh_batch_size' => (int) env('BSC_PENDING_REFRESH_BATCH_SIZE', 100),
    ],

];
