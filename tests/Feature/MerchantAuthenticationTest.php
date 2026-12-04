<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MerchantAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_merchant_routes_redirect_to_their_own_login_pages(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $this->get('/merchant/dashboard')->assertRedirect(route('merchant.login'));
        $this->get('/merchant/deposits')->assertRedirect(route('merchant.login'));

        $merchant = $this->createMerchant('Merchant One', 'merchant1@example.test');
        $this->actingAs($merchant['user'], 'merchant')
            ->get('/admin/dashboard')
            ->assertRedirect(route('admin.login'));

        auth('merchant')->logout();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'admin')
            ->get('/merchant/dashboard')
            ->assertRedirect(route('merchant.login'));
    }

    public function test_admin_and_merchant_logins_and_logouts_use_separate_guards(): void
    {
        $admin = User::factory()->create([
            'email' => 'guard-admin@example.test',
            'is_admin' => true,
            'password' => Hash::make('A secure admin password 123!'),
        ]);
        $merchant = $this->createMerchant('Guard Merchant', 'guard-merchant@example.test');

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'A secure admin password 123!',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->post(route('merchant.login.store'), [
            'email' => $merchant['user']->email,
            'password' => 'A secure merchant password 123!',
        ])->assertRedirect(route('merchant.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertAuthenticatedAs($merchant['user'], 'merchant');

        $this->post(route('merchant.logout'))->assertRedirect(route('merchant.login'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('merchant');

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_merchant_pages_only_query_the_authenticated_merchants_records(): void
    {
        $first = $this->createMerchant('Scoped Merchant One', 'scoped1@example.test');
        $second = $this->createMerchant('Scoped Merchant Two', 'scoped2@example.test');
        $firstRecords = $this->createMerchantRecords($first['merchant'], 'a');
        $secondRecords = $this->createMerchantRecords($second['merchant'], 'b');

        $this->actingAs($first['user'], 'merchant');

        $this->get(route('merchant.dashboard'))
            ->assertOk()
            ->assertSee($first['merchant']->name)
            ->assertSee($firstRecords['transaction_id'])
            ->assertDontSee($second['merchant']->name)
            ->assertDontSee($secondRecords['transaction_id']);
        $this->get(route('merchant.deposits'))
            ->assertOk()
            ->assertSee($firstRecords['hash'])
            ->assertDontSee($secondRecords['hash']);
        $this->get(route('merchant.wallets'))
            ->assertOk()
            ->assertSee($firstRecords['address'])
            ->assertDontSee($secondRecords['address']);
        $this->get(route('merchant.transactions'))
            ->assertOk()
            ->assertSee($firstRecords['transaction_id'])
            ->assertDontSee($secondRecords['transaction_id']);
    }

    public function test_suspended_or_soft_deleted_merchants_cannot_sign_in(): void
    {
        $suspended = $this->createMerchant('Suspended Merchant', 'suspended@example.test', 'suspended');
        $deleted = $this->createMerchant('Deleted Merchant', 'deleted@example.test');
        $deleted['merchant']->delete();

        foreach ([$suspended, $deleted] as $account) {
            $this->post(route('merchant.login.store'), [
                'email' => $account['user']->email,
                'password' => 'A secure merchant password 123!',
            ])->assertSessionHasErrors('email');
            $this->assertGuest('merchant');
        }
    }

    public function test_merchant_profile_changes_are_scoped_to_the_current_merchant(): void
    {
        $first = $this->createMerchant('Profile Merchant One', 'profile1@example.test');
        $second = $this->createMerchant('Profile Merchant Two', 'profile2@example.test');

        $this->actingAs($first['user'], 'merchant')
            ->put(route('merchant.profile.update'), [
                'merchant_name' => 'Updated Merchant One',
                'website' => 'https://merchant-one.example.test',
                'account_name' => 'Updated Account Name',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('merchants', [
            'id' => $first['merchant']->id,
            'name' => 'Updated Merchant One',
        ]);
        $this->assertDatabaseHas('merchants', [
            'id' => $second['merchant']->id,
            'name' => 'Profile Merchant Two',
        ]);
        $this->assertDatabaseHas('merchant_users', [
            'id' => $first['user']->id,
            'name' => 'Updated Account Name',
        ]);
    }

    private function createMerchant(string $name, string $email, string $status = 'active'): array
    {
        $merchant = Merchant::query()->create([
            'name' => $name,
            'status' => $status,
        ]);
        $merchantUser = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => $name.' Login',
            'email' => $email,
            'password' => 'A secure merchant password 123!',
        ]);

        return ['merchant' => $merchant, 'user' => $merchantUser];
    }

    private function createMerchantRecords(Merchant $merchant, string $marker): array
    {
        $wallet = Wallet::query()->create([
            'merchant_id' => $merchant->id,
            'owner_type' => 'customer',
            'owner_reference' => 'customer-'.$marker,
            'address' => '0x'.str_repeat($marker, 40),
            'source' => 'manual',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]);
        $hash = '0x'.str_repeat($marker, 64);
        Deposit::query()->create([
            'chain_id' => 97,
            'token_contract' => '0x'.str_repeat('c', 40),
            'transaction_hash' => $hash,
            'log_index' => 0,
            'wallet_id' => $wallet->id,
            'merchant_id' => $merchant->id,
            'sender_address' => '0x'.str_repeat('d', 40),
            'recipient_address' => $wallet->address,
            'amount_raw' => '0x'.str_repeat('0', 63).'1',
            'token_decimals' => 18,
            'block_number' => 100,
            'confirmations' => 12,
            'status' => Deposit::STATUS_CONFIRMED,
        ]);
        $transactionId = 'TX-'.$marker;
        Transaction::query()->create([
            'transaction_id' => $transactionId,
            'merchant_id' => $merchant->id,
            'type' => 'deposit',
            'amount' => 1,
            'status' => 'confirmed',
        ]);

        return [
            'hash' => $hash,
            'address' => $wallet->address,
            'transaction_id' => $transactionId,
        ];
    }
}
