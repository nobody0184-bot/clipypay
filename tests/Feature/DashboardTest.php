<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DemoDashboardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bsc.explorer_url' => 'https://testnet.bscscan.com']);

        Http::fake(function (Request $request) {
            $data = $request->data();

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => $data['id'],
                'result' => $data['method'] === 'eth_chainId' ? '0x61' : '0x1234',
            ]);
        });
    }

    public function test_dashboard_excludes_legacy_demo_rows_from_ledger_balances(): void
    {
        $this->seed(DemoDashboardSeeder::class);

        $this->signInAdmin()->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Demo data.')
            ->assertSee('Legacy transaction records')
            ->assertSee('No ledger balances have been posted.')
            ->assertSee('DEMO-DEP-0001');
    }

    public function test_dashboard_shows_empty_states_when_database_has_no_payment_data(): void
    {
        $this->signInAdmin()->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('No ledger balances have been posted.')
            ->assertSee('No settled volume in this period')
            ->assertSee('No posted journal entries.')
            ->assertDontSee('Demo data.');
    }

    public function test_dashboard_accepts_only_supported_chart_ranges(): void
    {
        $this->signInAdmin()->get('/admin/dashboard?range=30')->assertOk();
        $this->get('/admin/dashboard?range=14')->assertNotFound();
    }

    public function test_security_section_discloses_unconfigured_controls(): void
    {
        $this->signInAdmin()->get('/admin/security')
            ->assertOk()
            ->assertSee('Admin login is enabled for wallet and deposit tools.')
            ->assertSee('Withdrawal limits')
            ->assertSee('Webhook security');
    }

    public function test_explorer_link_requires_valid_bnb_transaction_hash(): void
    {
        $invalid = Transaction::create([
            'transaction_id' => 'TEST-INVALID-HASH',
            'type' => 'deposit',
            'amount' => 12,
            'network' => 'BSC Testnet',
            'tx_hash' => '0xnot-a-hash',
        ]);
        $valid = Transaction::create([
            'transaction_id' => 'TEST-VALID-HASH',
            'type' => 'deposit',
            'amount' => 12,
            'network' => 'BSC Testnet',
            'tx_hash' => '0x'.str_repeat('a', 64),
        ]);

        $this->assertNull($invalid->explorer_url);
        $this->assertSame('https://testnet.bscscan.com/tx/0x'.str_repeat('a', 64), $valid->explorer_url);
    }

    private function signInAdmin(): static
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]), 'admin');
    }
}
