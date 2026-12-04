<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\MerchantResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AdminMerchantManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_edit_a_merchant_and_login_credentials(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin');
        $this->get(route('admin.merchants.index'))->assertOk()->assertSee('Merchant management');
        $this->get(route('admin.merchants.create'))->assertOk()->assertSee('Create merchant account');

        $this->post(route('admin.merchants.store'), [
            'name' => 'Created Merchant',
            'website' => 'https://created.example.test',
            'status' => 'active',
            'login_name' => 'Created Login',
            'email' => 'created@example.test',
            'password' => 'A secure merchant password 123!',
            'password_confirmation' => 'A secure merchant password 123!',
        ])->assertRedirect();

        $merchant = Merchant::query()->where('name', 'Created Merchant')->firstOrFail();
        $merchantUser = MerchantUser::query()->where('email', 'created@example.test')->firstOrFail();
        $this->get(route('admin.merchants.show', $merchant))->assertOk()->assertSee('Created Merchant');
        $this->get(route('admin.merchants.edit', $merchant))->assertOk()->assertSee('Edit Created Merchant');
        $this->assertSame($merchant->id, $merchantUser->merchant_id);
        $this->assertTrue(Hash::check('A secure merchant password 123!', $merchantUser->password));
        $this->assertNotSame('A secure merchant password 123!', $merchantUser->password);

        $this->put(route('admin.merchants.update', $merchant), [
            'name' => 'Edited Merchant',
            'website' => 'https://edited.example.test',
            'login_name' => 'Edited Login',
            'email' => 'edited@example.test',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect();

        $this->assertDatabaseHas('merchants', [
            'id' => $merchant->id,
            'name' => 'Edited Merchant',
        ]);
        $this->assertDatabaseHas('merchant_users', [
            'id' => $merchantUser->id,
            'name' => 'Edited Login',
            'email' => 'edited@example.test',
        ]);
        $this->assertTrue(Hash::check('A secure merchant password 123!', $merchantUser->fresh()->password));
    }

    public function test_admin_can_assign_login_credentials_to_an_existing_merchant(): void
    {
        $merchant = Merchant::query()->create([
            'name' => 'Existing Merchant',
            'status' => 'active',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin')
            ->put(route('admin.merchants.update', $merchant), [
                'name' => 'Existing Merchant',
                'website' => '',
                'login_name' => 'Existing Merchant Login',
                'email' => 'existing-merchant@example.test',
                'password' => 'An initial merchant password 123!',
                'password_confirmation' => 'An initial merchant password 123!',
            ])
            ->assertRedirect();

        $merchantUser = MerchantUser::query()
            ->where('merchant_id', $merchant->id)
            ->firstOrFail();

        $this->assertSame('existing-merchant@example.test', $merchantUser->email);
        $this->assertTrue(Hash::check('An initial merchant password 123!', $merchantUser->password));
    }

    public function test_admin_can_suspend_activate_and_soft_delete_without_removing_financial_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin, 'admin');
        $merchant = Merchant::query()->create(['name' => 'Lifecycle Merchant', 'status' => 'active']);
        $merchantUser = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Lifecycle Login',
            'email' => 'lifecycle@example.test',
            'password' => 'A secure merchant password 123!',
        ]);
        $wallet = Wallet::query()->create([
            'merchant_id' => $merchant->id,
            'owner_type' => 'customer',
            'owner_reference' => 'lifecycle-customer',
            'address' => '0x'.str_repeat('a', 40),
            'source' => 'manual',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]);
        $deposit = Deposit::query()->create([
            'chain_id' => 97,
            'token_contract' => '0x'.str_repeat('c', 40),
            'transaction_hash' => '0x'.str_repeat('b', 64),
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

        $this->patch(route('admin.merchants.status', $merchant), ['status' => 'suspended'])
            ->assertRedirect();
        $this->assertDatabaseHas('merchants', ['id' => $merchant->id, 'status' => 'suspended']);
        $this->post(route('merchant.login.store'), [
            'email' => $merchantUser->email,
            'password' => 'A secure merchant password 123!',
        ])->assertSessionHasErrors('email');

        $this->patch(route('admin.merchants.status', $merchant), ['status' => 'active'])
            ->assertRedirect();
        $this->assertDatabaseHas('merchants', ['id' => $merchant->id, 'status' => 'active']);

        $this->delete(route('admin.merchants.destroy', $merchant))->assertRedirect(route('admin.merchants.index'));
        $this->assertSoftDeleted('merchants', ['id' => $merchant->id]);
        $this->assertDatabaseHas('wallets', ['id' => $wallet->id, 'merchant_id' => $merchant->id]);
        $this->assertDatabaseHas('deposits', [
            'id' => $deposit->id,
            'merchant_id' => $merchant->id,
            'status' => Deposit::STATUS_CONFIRMED,
        ]);

        $this->post(route('admin.merchants.restore', $merchant->id))->assertRedirect();
        $this->assertDatabaseHas('merchants', [
            'id' => $merchant->id,
            'status' => 'suspended',
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('merchant_users', ['id' => $merchantUser->id, 'merchant_id' => $merchant->id]);
    }

    public function test_admin_can_request_a_merchant_password_reset_without_exposing_the_token(): void
    {
        Notification::fake();
        $merchant = Merchant::query()->create(['name' => 'Reset Merchant', 'status' => 'active']);
        $merchantUser = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Reset Login',
            'email' => 'reset@example.test',
            'password' => 'A secure merchant password 123!',
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin')
            ->post(route('admin.merchants.password-reset', $merchant))
            ->assertSessionHas('status');

        Notification::assertSentTo($merchantUser, MerchantResetPasswordNotification::class);
    }

    public function test_reset_links_are_not_written_to_the_log_mailer(): void
    {
        config(['mail.default' => 'log']);
        $merchant = Merchant::query()->create(['name' => 'Log Mail Merchant', 'status' => 'active']);
        $merchantUser = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Log Mail Login',
            'email' => 'log-mail@example.test',
            'password' => 'A secure merchant password 123!',
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin')
            ->post(route('admin.merchants.password-reset', $merchant))
            ->assertStatus(503);

        $this->post(route('merchant.password.email'), [
            'email' => 'unknown-log-mail@example.test',
        ])->assertStatus(503);

        $this->assertDatabaseMissing('merchant_password_reset_tokens', ['email' => $merchantUser->email]);
    }

    public function test_merchant_password_reset_token_is_one_time_and_password_is_hashed(): void
    {
        $merchant = Merchant::query()->create(['name' => 'Password Reset Merchant', 'status' => 'active']);
        $merchantUser = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => 'Password Reset Login',
            'email' => 'password-reset@example.test',
            'password' => 'A secure merchant password 123!',
        ]);
        $token = Password::broker('merchant-users')->createToken($merchantUser);

        $this->post(route('merchant.password.update'), [
            'token' => $token,
            'email' => $merchantUser->email,
            'password' => 'A different secure password 456!',
            'password_confirmation' => 'A different secure password 456!',
        ])->assertRedirect(route('merchant.login'));

        $this->assertTrue(Hash::check('A different secure password 456!', $merchantUser->fresh()->password));
        $this->assertDatabaseMissing('merchant_password_reset_tokens', ['email' => $merchantUser->email]);
    }
}
