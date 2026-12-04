# ClipyPay

ClipyPay is a Laravel 12 BSC Testnet payment-monitoring starter with an exact-amount, double-entry merchant ledger. Confirmed deposits are credited only after token, receipt, canonical block, decimals, and active merchant-wallet checks. The application does not sign transactions or send payouts.

## Local setup

Requirements: PHP 8.2+, Composer, Node.js, npm, and Laragon MySQL. The local database is MySQL at `127.0.0.1:3306`, database `clipypay`, using Laragon's default `root` account with an empty password. Keep `.env` private and do not overwrite existing application or blockchain settings.

Start MySQL from Laragon. Create the database once if it does not exist (this does not delete existing databases):

```powershell
$mysql = Get-ChildItem C:\laragon\bin\mysql\*\bin\mysql.exe | Select-Object -First 1 -ExpandProperty FullName
& $mysql -u root -e "CREATE DATABASE IF NOT EXISTS clipypay CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Set these database values in the project-root `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=clipypay
DB_USERNAME=root
DB_PASSWORD=
```

Then run from PowerShell in the project root:

```powershell
composer install
php artisan config:clear
php artisan migrate
npm install
npm run build
php artisan clipypay:admin:create
php artisan serve --host=127.0.0.1 --port=8012
```

The admin command asks for a name, email, and password using masked password input; alternatively, set `CLIPYPAY_ADMIN_NAME`, `CLIPYPAY_ADMIN_EMAIL`, and `CLIPYPAY_ADMIN_PASSWORD` in the untracked local `.env`. Use a unique password of at least 12 characters. Passwords are stored as hashes. The command only creates accounts in the `local` environment; there is no public admin sign-up. Admins sign in at `http://127.0.0.1:8012/admin/login`, then use `/admin/dashboard` and Merchant management to create merchant logins. Merchants sign in separately at `/merchant/login` and are redirected to their own dashboard.

If you are setting up from a fresh clone, copy `.env.example` to `.env`, set `APP_KEY` with `php artisan key:generate`, and configure the MySQL database above. Migrations create missing schema only; do not use `migrate:fresh` or `db:wipe`. Existing SQLite files are not overwritten or automatically imported. To preserve SQLite data, back up both databases and copy only reviewed application rows in a transaction; do not copy SQLite's `migrations` table over MySQL's migration history.

The PHPUnit suite is isolated to an in-memory SQLite database through `phpunit.xml`; tests do not use either your MySQL database or `database/database.sqlite`.

## BNB Smart Chain Testnet

Configure `BSC_NETWORK=testnet`, `BSC_RPC_URL`, `BSC_CHAIN_ID=97`, `BSC_EXPLORER_URL`, and `BSC_NATIVE_CURRENCY=tBNB` in `.env`. RPC timeout values are configurable with `BSC_RPC_TIMEOUT` and `BSC_RPC_CONNECT_TIMEOUT`. The supplied `.env.example` points to the public BSC Testnet RPC and testnet explorer. If that RPC supports health checks but rejects `eth_getLogs`, set `BSC_LOGS_RPC_URL` to a separate BSC Testnet provider that supports log queries; if blank, log scanning uses `BSC_RPC_URL`. The scanner verifies the log endpoint is chain ID 97, splits multi-block queries on `-32005` within a bounded request budget, and fails without advancing the cursor if a single-block query is still rejected.

The dashboard checks `eth_chainId` and `eth_blockNumber` and reports the connection state, expected network, block height, response time, and last successful check. If the endpoint is unreachable or returns the wrong chain, the dashboard shows the RPC error. Verify connectivity from the CLI with:

```sh
php artisan blockchain:health
```

The RPC service is read-only and currently supports chain ID, block height, native balance reads, transaction lookup, and receipt lookup. It does not create wallets, sign or broadcast transactions, credit balances, or assume a USDT contract address. Testnet status reads require outbound HTTPS access to the configured endpoint.

## Unofficial BSC Testnet integration token

The separate [`test-token/`](./test-token/) Hardhat project builds an unofficial test ERC-20 named **ClipyPay Test USDT** (`cUSDT`), with 18 decimals and an owner-only mint function. It is only for BSC Testnet integration testing; it is **not official USDT**, has no value, and must never be deployed or used on BNB Smart Chain Mainnet. The contract constructor and both deployment/mint scripts enforce BSC Testnet chain ID 97. Nothing deploys automatically.

To obtain test BNB, create a dedicated test wallet and request tBNB for its public address from the [official BNB Chain Testnet Faucet](https://www.bnbchain.org/en/testnet-faucet). Follow the faucet's current eligibility and rate limits. Deployment fees are paid only in testnet tBNB; never supply a production wallet or production key.

From `test-token/`, install dependencies and run the local contract tests:

```sh
npm ci
npm test
```

For a manual testnet deployment, copy `test-token/.env.example` to `test-token/.env`. Set `BSC_TESTNET_RPC_URL` if needed and `BSC_TESTNET_DEPLOYER_PRIVATE_KEY` to a **dedicated testnet-only** account key with a small amount of tBNB. Keep this local `.env` untracked and do not send private keys to anyone. `TEST_TOKEN_OWNER` is optional; when blank, the deployer account owns the mint function. Deploy only by explicitly running:

```sh
npm run deploy:testnet
```

Record the printed contract address and deployment block. To mint test tokens, set `TEST_TOKEN_CONTRACT_ADDRESS`, `TEST_TOKEN_RECIPIENT`, and `TEST_TOKEN_MINT_AMOUNT` in `test-token/.env`, then run `npm run mint:testnet` with the owner account key. Mint amounts are human-readable cUSDT amounts and are converted using 18 decimals.

For integration, set `BSC_USDT_CONTRACT_ADDRESS` in the isolated ClipyPay **local/test environment only** to the deployed cUSDT address. Set `BSC_SCAN_START_BLOCK` to the contract deployment block if scanning from deployment is required; otherwise the first scan starts at the latest block. Keep the contract setting blank in production. The existing scanner remains configured for exactly one token address at a time; it does not accept arbitrary token contracts or treat cUSDT as official USDT.

## Manual cUSDT deposit test flow

This is a read-only **BSC Testnet, chain ID 97** integration. The configured token is the unofficial ClipyPay Test USDT (`cUSDT`) contract from `test-token/`, not official USDT. The contract address is intentionally blank until you deploy it. Never set the cUSDT test address in a production environment.

### 1. Deploy the test token

Use the BNB Chain Testnet Faucet for tBNB, configure a dedicated testnet-only deployer account in `test-token/.env`, run the local contract tests, then explicitly run `npm run deploy:testnet`. No private key should be pasted into this application, chat, source code, or a terminal command. The deploy script and contract reject non-testnet chain IDs.

From the project root, run these PowerShell commands:

```powershell
Set-Location test-token
Copy-Item .env.example .env
npm ci
npm test
```

Edit `test-token/.env` locally to add the testnet-only key and tBNB-funded owner settings, then deploy manually:

```powershell
npm run deploy:testnet
Set-Location ..
```

The script prints the contract address and owner. Use only a disposable testnet account; never use or share a production key.

### 2. Configure ClipyPay

After deployment, edit the project-root `.env` and set the address printed by the deploy script. Keep the token decimals at 18 for cUSDT:

```dotenv
BSC_NETWORK=testnet
BSC_CHAIN_ID=97
BSC_USDT_CONTRACT_ADDRESS=0x<deployed-cUSDT-contract-address>
BSC_USDT_DECIMALS=18
BSC_SCAN_START_BLOCK=<contract-deployment-block>
```

Do not include the angle brackets in the values. Set `BSC_SCAN_START_BLOCK` before the first scanner run so it can include transfers from deployment onward. An existing cursor does not rewind when this setting changes. Clear Laravel's cached configuration after editing:

```powershell
php artisan config:clear
php artisan blockchain:health
php artisan migrate
```

Each scan reads the configured contract's ERC-20 `decimals()` using `eth_call` and stops if it differs from `BSC_USDT_DECIMALS`. Confirmed deposit amounts are formatted from their exact 256-bit raw event values without floating-point rounding; the raw value and decimals are retained for audit.

### 3. Register a receiving address

Create a local admin account as described in Local setup, open `http://127.0.0.1:8012/admin/login`, then open Wallets. Enter the merchant/test workspace name, a label such as `customer-test-001`, and the **public BSC Testnet receiving address**. The registration is watch-only and is used by the existing scanner to match recipients. The wallet page has no private-key or seed-phrase fields; address generation stays disabled.

### 4. Send a real testnet token transfer

Use two testnet addresses: the sender needs tBNB for gas and cUSDT; the receiving address must be registered above. Use the test-token owner's `npm run mint:testnet` only to mint cUSDT to your sender address. Add the deployed cUSDT contract to a testnet wallet if needed, then make an ordinary cUSDT transfer from the sender to the registered receiving address. This must be an actual BSC Testnet transaction; do not create database rows or use the dashboard demo seeder as a deposit.

Set `TEST_TOKEN_CONTRACT_ADDRESS`, `TEST_TOKEN_RECIPIENT`, and `TEST_TOKEN_MINT_AMOUNT` in `test-token/.env` before running the mint script. `TEST_TOKEN_RECIPIENT` is the sender address you control, not a Laravel-generated address. From the `test-token` directory, run `npm run mint:testnet`. The sender's mint event may appear as Unmatched unless that sender is also registered; the subsequent transfer to the receiving address should match it.

### 5. Scan and verify

Run one bounded scan manually:

```powershell
php artisan blockchain:scan-deposits
```

Repeat the command to advance through configured block batches, or start the local scheduler in a second terminal:

```powershell
php artisan schedule:work
```

Open Deposits while signed in to see the full transaction hash, formatted cUSDT amount, block, confirmations, and status. Wait for `BSC_CONFIRMATIONS_REQUIRED` confirmations. A deposit is not verified until an actual transaction appears on BSC Testnet and is visible in this page; no real deposit has been assumed or claimed by this setup. The scanner stores deposit events separately from the legacy transaction table and sends eligible deposits through the verified ledger-credit flow; it never sends payouts.

The scanner is configured for one environment-provided token address at a time, verifies chain ID 97 and the configured token decimals, and deduplicates by chain, transaction hash, and log index. Confirmed matched deposits are passed through the ledger credit service; the service re-verifies the receipt, canonical block, decimals, amount, and active merchant wallet before posting balanced journal entries. `php artisan ledger:credit-confirmed-deposits --deposit=<id>` safely retries a specific confirmed deposit; duplicate execution returns the existing credit. `php artisan blockchain:reconcile-deposits` checks credited receipts against canonical blocks and writes compensating entries if a reorganization invalidates a credit. The scheduler runs reconciliation every five minutes. RPC retries, batch size, start block, and confirmation count are environment-configurable. No Mainnet mode or payout signing is enabled.

## Wallet and admin security

Wallet and deposit pages require an authenticated admin account. Admins use the existing `users` table and admin-only session guard. Merchant sign-ins use a separate `merchant_users` table, guard, reset-token table, and session key; merchant passwords are hashed. Web sign-up is disabled and both login endpoints are rate-limited. Admins can create, edit, suspend, activate, soft-delete, restore, and send password-reset links for merchants. Configure a private email transport before using reset links; the app refuses to send them through `log` or `array` mailers so tokens are not leaked or silently discarded. An admin can set a new password from the merchant edit form. Deletion disables access but preserves wallets, deposits, and transaction history. Merchant dashboards query only the authenticated merchant's linked records. Public addresses remain validated, normalized, unique, and watch-only. Private keys and seed phrases are never requested, stored, or used by Laravel.

Merchant balances are asset-specific and use immutable double-entry journal entries with arbitrary-precision atomic-unit strings; pending deposits remain non-spendable until verified and credited. Admin-only ledger services support audited manual balance adjustments and full deposit refunds; they do not broadcast transactions. The legacy `transactions` table is retained for historical/demo display only and never contributes to ledger balances. Withdrawal workflows, payout signing, API keys, and webhooks are not implemented.

## Merchant payment requests and address allocation

Authenticated merchants can open **Payment requests** in the merchant dashboard (`/merchant/payment-requests`) to create, list, inspect, and cancel BSC Testnet cUSDT requests. Amounts are stored as exact atomic-unit decimal strings; requests have a unique public reference and optional merchant idempotency reference. Status changes are written to immutable payment-request events, and due requests are expired by the scheduler every minute (the merchant list/detail pages also refresh expiry state).

Each request has a separate address-allocation record and immutable allocation history. Allocation delegates through the existing `WalletManager`/`WalletProvisioner` boundary and uses a stable idempotency key. The default `UnconfiguredWalletProvisioner` intentionally fails closed: no address is generated, and the dashboard states that provisioning is disabled. To enable testnet allocation, an approved external testnet wallet/key-management provider must be implemented and bound as `WalletProvisioner`; it must honor repeated idempotency keys by returning the same wallet, return a BSC Testnet address and non-secret signer reference, and never return or persist private keys or seed phrases. No external provider API is assumed or connected by this phase. Existing watch-only wallet registration remains separate and cannot allocate an address to a request.

The allocator rejects non-testnet or mismatched token configuration, inactive/revoked wallets, addresses with prior deposit records, and addresses already assigned to another request. A failed or unconfigured attempt is recorded for audit and can be retried from the request details page after provider configuration. Do not treat a request as payable until its details page shows an active receiving address.

Allowed lifecycle transitions:

- `pending` → `partially_paid`, `paid`, `overpaid`, `expired`, or `cancelled`
- `partially_paid` → `paid`, `overpaid`, `underpaid`, or `cancelled`
- `paid` → `overpaid` if an additional confirmed deposit is applied
- `overpaid`, `expired`, `cancelled`, and `underpaid` are terminal
- Expiration sets an empty request to `expired`; a partially paid request becomes `underpaid`

A request is not marked paid merely because a transfer is detected: applying a payment requires a confirmed deposit that has already passed the existing verification and ledger-credit flow. Phase 2 does not associate scanner detections with payment requests, provide a public checkout page, or implement API credentials or webhooks. Until scanner matching is implemented, address allocation is only a testnet receiving-address setup; use only the configured test token and never real funds.

Secure external wallet generation remains disabled. The admin login does not configure two-factor authentication, login history, API keys, or webhook security; do not use this local test workspace for real funds.

## Optional demo records

For an interface preview only, seed clearly marked sample records:

```sh
php artisan db:seed
```

Do not run this seeder for the manual deposit test. It inserts `DEMO-` transaction rows with no hashes; the dashboard labels them as demo data and they are not blockchain activity. Demo rows do not affect available, pending, reserved, deposit, or withdrawal ledger totals.

## Blockchain and security boundary

Blockchain monitoring is read-only and does not generate wallets, sign or broadcast transactions, or execute payouts. Verified confirmed deposits create internal ledger credits; these are accounting records, not custody guarantees or evidence that funds are available for withdrawal. Explorer links are rendered only for valid BSC Testnet transaction hashes. Do not put signing credentials or private keys in the web application; use a separate custody/signing service and an authenticated, audited integration before processing real payments.
