<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use App\Services\Wallets\WatchOnlyWalletRegistrar;
use App\Services\Wallets\WalletProvisioner;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WalletManagementController extends Controller
{
    public function index(WalletProvisioner $provisioner): View
    {
        return view('wallets.index', [
            'wallets' => Wallet::query()->with('merchant')->latest()->paginate(10),
            'totalWallets' => Wallet::query()->count(),
            'activeWallets' => Wallet::query()->where('status', 'active')->count(),
            'provisionerConfigured' => $provisioner->isConfigured(),
            'tokenContractConfigured' => config('services.bsc.network') === 'testnet'
                && (int) config('services.bsc.chain_id') === 97
                && is_string(config('services.bsc.usdt_contract_address'))
                && BscAddress::isValid(config('services.bsc.usdt_contract_address')),
            'tokenDecimals' => (int) config('services.bsc.usdt_decimals', 18),
        ]);
    }

    public function store(Request $request, WatchOnlyWalletRegistrar $registrar): RedirectResponse
    {
        $validated = $request->validate([
            'merchant_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:42'],
            'owner_type' => ['required', 'in:merchant,customer'],
            'owner_reference' => ['required', 'string', 'max:191'],
        ]);

        try {
            DB::transaction(function () use ($validated, $registrar): void {
                $merchantName = trim($validated['merchant_name']);
                $merchant = Merchant::query()->firstOrCreate(
                    ['name' => $merchantName],
                    ['status' => 'active'],
                );

                $registrar->register(
                    $merchant,
                    $validated['address'],
                    $validated['owner_type'],
                    $validated['owner_reference'],
                );
            });
        } catch (InvalidArgumentException $exception) {
            $field = str_contains($exception->getMessage(), 'owner')
                ? 'owner_reference'
                : 'address';

            throw ValidationException::withMessages([
                $field => $exception->getMessage(),
            ]);
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'address' => 'That address or merchant owner is already registered.',
            ]);
        }

        return redirect()
            ->route('wallets.index')
            ->with('status', 'Public BSC Testnet address registered. No keys were created or stored.');
    }

    public function updateStatus(Request $request, Wallet $wallet): RedirectResponse
    {
        abort_unless($wallet->source === 'manual', 404);

        $validated = $request->validate([
            'status' => ['required', 'in:active,revoked'],
        ]);

        $wallet->update(['status' => $validated['status']]);

        return redirect()
            ->route('wallets.index')
            ->with('status', 'Watch address status updated.');
    }
}
