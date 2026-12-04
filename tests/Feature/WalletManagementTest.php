<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use App\Services\Wallets\ProvisionedWallet;
use App\Services\Wallets\WalletManager;
use App\Services\Wallets\WalletProvisioner;
use App\Services\Wallets\WalletProvisioningException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class WalletManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_management_page_shows_empty_state_and_disables_generation(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin, 'admin')->get('/wallets')
            ->assertOk()
            ->assertSee('Key generation disabled')
            ->assertSee('No secure signing or key-management service is configured.')
            ->assertSee('No deposit wallets yet')
            ->assertSee('Register watch-only address')
            ->assertDontSee('0x'.str_repeat('a', 40));
    }

    public function test_default_wallet_provisioner_fails_closed(): void
    {
        $merchant = Merchant::create(['name' => 'Wallet Test Merchant', 'status' => 'active']);
        $provisioner = app(WalletProvisioner::class);

        $this->assertFalse($provisioner->isConfigured());
        $this->expectException(WalletProvisioningException::class);
        $this->expectExceptionMessage('Wallet generation is disabled.');

        app(WalletManager::class)->provisionDepositWallet($merchant, 'customer', 'customer-123');
    }

    public function test_wallet_manager_registers_only_valid_external_testnet_addresses(): void
    {
        $merchant = Merchant::create(['name' => 'Wallet Test Merchant', 'status' => 'active']);
        $provisioner = new class implements WalletProvisioner
        {
            public int $calls = 0;

            public function isConfigured(): bool
            {
                return true;
            }

            public function provision(
                Merchant $merchant,
                string $ownerType,
                string $ownerReference,
                string $idempotencyKey,
            ): ProvisionedWallet {
                $this->calls++;

                return new ProvisionedWallet('0x'.str_repeat('A', 40), 'kms:wallets/test-key', 97);
            }
        };
        $this->app->instance(WalletProvisioner::class, $provisioner);
        $manager = app(WalletManager::class);

        $wallet = $manager->provisionDepositWallet($merchant, 'customer', 'customer-123');
        $again = $manager->provisionDepositWallet($merchant, 'customer', 'customer-123');

        $this->assertSame($wallet->id, $again->id);
        $this->assertSame(1, $provisioner->calls);
        $this->assertSame('0x'.str_repeat('a', 40), $wallet->address);
        $this->assertSame('BSC Testnet', $wallet->network);
        $this->assertSame(97, $wallet->chain_id);
        $this->assertSame('kms:wallets/test-key', $wallet->signer_reference);
        $columns = Schema::getColumnListing('wallets');
        $this->assertNotContains('private_key', $columns);
        $this->assertNotContains('seed_phrase', $columns);
    }

    public function test_wallet_manager_rejects_wrong_chain_and_invalid_signer_addresses(): void
    {
        $merchant = Merchant::create(['name' => 'Wallet Test Merchant', 'status' => 'active']);
        $provisioner = new class implements WalletProvisioner
        {
            public function isConfigured(): bool
            {
                return true;
            }

            public function provision(
                Merchant $merchant,
                string $ownerType,
                string $ownerReference,
                string $idempotencyKey,
            ): ProvisionedWallet {
                return new ProvisionedWallet('not-an-address', 'kms:wallets/test-key', 56);
            }
        };
        $this->app->instance(WalletProvisioner::class, $provisioner);

        try {
            app(WalletManager::class)->provisionDepositWallet($merchant, 'customer', 'customer-456');
            $this->fail('A wrong-chain signer response must be rejected.');
        } catch (WalletProvisioningException $exception) {
            $this->assertSame('The key-management service returned a wallet for the wrong chain.', $exception->getMessage());
        }

        $provisioner = new class implements WalletProvisioner
        {
            public function isConfigured(): bool
            {
                return true;
            }

            public function provision(
                Merchant $merchant,
                string $ownerType,
                string $ownerReference,
                string $idempotencyKey,
            ): ProvisionedWallet {
                return new ProvisionedWallet('not-an-address', 'kms:wallets/test-key', 97);
            }
        };
        $this->app->instance(WalletProvisioner::class, $provisioner);

        $this->expectException(WalletProvisioningException::class);
        $this->expectExceptionMessage('The key-management service returned an invalid wallet address.');

        app(WalletManager::class)->provisionDepositWallet($merchant, 'customer', 'customer-456');
    }

    public function test_wallet_manager_rejects_unscoped_signer_material(): void
    {
        $merchant = Merchant::create(['name' => 'Wallet Test Merchant', 'status' => 'active']);
        $provisioner = new class implements WalletProvisioner
        {
            public function isConfigured(): bool
            {
                return true;
            }

            public function provision(
                Merchant $merchant,
                string $ownerType,
                string $ownerReference,
                string $idempotencyKey,
            ): ProvisionedWallet {
                return new ProvisionedWallet('0x'.str_repeat('c', 40), 'unscoped-reference', 97);
            }
        };
        $this->app->instance(WalletProvisioner::class, $provisioner);

        $this->expectException(WalletProvisioningException::class);
        $this->expectExceptionMessage('invalid non-secret signer reference');

        app(WalletManager::class)->provisionDepositWallet($merchant, 'customer', 'customer-789');
    }

    public function test_wallet_addresses_are_validated_and_normalized(): void
    {
        $this->assertSame('0x'.str_repeat('a', 40), BscAddress::normalize('0x'.str_repeat('A', 40)));
        $this->assertFalse(BscAddress::isValid('0x1234'));

        $this->expectException(InvalidArgumentException::class);
        BscAddress::normalize('0x1234');
    }

    public function test_duplicate_addresses_are_rejected_even_with_different_letter_case(): void
    {
        $merchant = Merchant::create(['name' => 'Wallet Test Merchant', 'status' => 'active']);
        $address = '0x'.str_repeat('a', 40);
        $this->createWallet($merchant, 'customer', 'customer-1', $address);

        $this->expectException(QueryException::class);
        $this->createWallet($merchant, 'customer', 'customer-2', '0x'.str_repeat('A', 40));
    }

    public function test_owner_reference_is_unique_per_merchant_but_can_repeat_for_another_merchant(): void
    {
        $firstMerchant = Merchant::create(['name' => 'First Merchant', 'status' => 'active']);
        $secondMerchant = Merchant::create(['name' => 'Second Merchant', 'status' => 'active']);
        $this->createWallet($firstMerchant, 'customer', 'external-customer-1', '0x'.str_repeat('a', 40));
        $this->createWallet($secondMerchant, 'customer', 'external-customer-1', '0x'.str_repeat('b', 40));

        $this->expectException(QueryException::class);
        $this->createWallet($firstMerchant, 'customer', 'external-customer-1', '0x'.str_repeat('c', 40));
    }

    private function createWallet(Merchant $merchant, string $ownerType, string $ownerReference, string $address): Wallet
    {
        return Wallet::query()->create([
            'merchant_id' => $merchant->id,
            'owner_type' => $ownerType,
            'owner_reference' => $ownerReference,
            'address' => $address,
            'signer_reference' => 'kms:wallets/'.$merchant->id.'/'.$ownerType.'/'.$ownerReference,
            'source' => 'external',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]);
    }
}
