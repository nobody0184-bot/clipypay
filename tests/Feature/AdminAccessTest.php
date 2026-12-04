<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_and_deposit_pages_require_admin_authentication(): void
    {
        $this->get('/wallets')->assertRedirect(route('admin.login'));
        $this->get('/deposits')->assertRedirect(route('admin.login'));
        $this->post('/wallets')->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_sign_in_and_non_admin_account_is_denied(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'password' => Hash::make('A secure local password 123!'),
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'A secure local password 123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->get('/wallets')->assertOk()->assertSee('Register a public test address');

        Auth::guard('admin')->logout();
        $user = User::factory()->create([
            'password' => Hash::make('A secure local password 456!'),
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'A secure local password 456!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_admin_can_register_public_watch_address_without_key_material(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $address = '0x'.str_repeat('a', 40);

        $this->actingAs($admin, 'admin')->post(route('wallets.store'), [
            'merchant_name' => 'Local cUSDT Test Merchant',
            'address' => '0x'.strtoupper(substr($address, 2)),
            'owner_type' => 'customer',
            'owner_reference' => 'test-customer-001',
        ])->assertRedirect(route('wallets.index'));

        $this->get(route('wallets.index'))
            ->assertOk()
            ->assertDontSee('name="private_key"', false)
            ->assertDontSee('name="seed_phrase"', false);
        $this->assertDatabaseHas('wallets', [
            'address' => $address,
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'source' => 'manual',
            'status' => 'active',
            'signer_reference' => null,
        ]);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('deposits', 0);
        $this->assertNotContains('private_key', Schema::getColumnListing('wallets'));
        $this->assertNotContains('seed_phrase', Schema::getColumnListing('wallets'));
    }

    public function test_admin_can_revoke_and_reactivate_only_manual_watch_addresses(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $wallet = Wallet::query()->create([
            'merchant_id' => \App\Models\Merchant::create([
                'name' => 'Watch Status Merchant',
                'status' => 'active',
            ])->id,
            'owner_type' => 'customer',
            'owner_reference' => 'status-test-customer',
            'address' => '0x'.str_repeat('b', 40),
            'source' => 'manual',
            'signer_reference' => null,
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'admin')
            ->patch(route('wallets.status', $wallet), ['status' => 'revoked'])
            ->assertRedirect(route('wallets.index'));

        $this->assertDatabaseHas('wallets', ['id' => $wallet->id, 'status' => 'revoked']);

        $this->patch(route('wallets.status', $wallet), ['status' => 'active'])
            ->assertRedirect(route('wallets.index'));

        $this->assertDatabaseHas('wallets', ['id' => $wallet->id, 'status' => 'active']);
    }

    public function test_invalid_and_duplicate_public_addresses_are_rejected(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'admin');

        $this->from('/wallets')->post(route('wallets.store'), [
            'merchant_name' => 'Validation Test Merchant',
            'address' => 'not-an-address',
            'owner_type' => 'customer',
            'owner_reference' => 'validation-customer',
        ])->assertSessionHasErrors('address');

        $this->post(route('wallets.store'), [
            'merchant_name' => 'Validation Test Merchant',
            'address' => '0x'.str_repeat('c', 40),
            'owner_type' => 'customer',
            'owner_reference' => 'validation-customer',
        ])->assertRedirect(route('wallets.index'));

        $this->from('/wallets')->post(route('wallets.store'), [
            'merchant_name' => 'Another Test Merchant',
            'address' => '0x'.str_repeat('c', 40),
            'owner_type' => 'customer',
            'owner_reference' => 'another-customer',
        ])->assertSessionHasErrors('address');

        $this->assertDatabaseCount('wallets', 1);
        $this->assertDatabaseCount('merchants', 1);
    }
}
