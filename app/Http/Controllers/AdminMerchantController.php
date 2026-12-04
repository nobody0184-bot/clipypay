<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Services\Auth\MerchantPasswordResetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminMerchantController extends Controller
{
    public function index(): View
    {
        return view('admin.merchants.index', [
            'merchants' => Merchant::withTrashed()
                ->with('merchantUsers')
                ->withCount(['wallets', 'deposits', 'transactions'])
                ->latest()
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.merchants.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
            'login_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:merchant_users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $validated['email'] = strtolower(trim($validated['email']));

        $merchant = DB::transaction(function () use ($validated): Merchant {
            $merchant = Merchant::query()->create([
                'name' => trim($validated['name']),
                'website' => $validated['website'],
                'status' => $validated['status'],
            ]);

            $merchant->merchantUsers()->create([
                'name' => trim($validated['login_name']),
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            return $merchant;
        });

        return redirect()
            ->route('admin.merchants.show', $merchant)
            ->with('status', 'Merchant and login account created.');
    }

    public function show(
        Merchant $merchant,
        MerchantPasswordResetService $passwordResetService,
    ): View
    {
        $merchant->load('merchantUsers')->loadCount(['wallets', 'deposits', 'transactions']);

        return view('admin.merchants.show', [
            'merchant' => $merchant,
            'resetDeliveryConfigured' => $passwordResetService->deliveryConfigured(),
        ]);
    }

    public function edit(Merchant $merchant): View
    {
        $merchant->load('merchantUsers');

        return view('admin.merchants.edit', compact('merchant'));
    }

    public function update(Request $request, Merchant $merchant): RedirectResponse
    {
        $merchantUser = $merchant->merchantUsers()->first();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'login_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('merchant_users', 'email')->ignore($merchantUser?->id),
            ],
            'password' => [$merchantUser ? 'nullable' : 'required', 'string', 'min:12', 'confirmed'],
        ]);
        $validated['email'] = strtolower(trim($validated['email']));

        DB::transaction(function () use ($merchant, $merchantUser, $validated): void {
            $merchant->update([
                'name' => trim($validated['name']),
                'website' => $validated['website'],
            ]);

            $merchantUser ??= $merchant->merchantUsers()->make();
            $merchantUser->fill([
                'name' => trim($validated['login_name']),
                'email' => $validated['email'],
            ]);

            if (! empty($validated['password'])) {
                $merchantUser->password = $validated['password'];
            }

            $merchantUser->save();
        });

        return redirect()
            ->route('admin.merchants.show', $merchant)
            ->with('status', 'Merchant information and login credentials updated.');
    }

    public function updateStatus(Request $request, Merchant $merchant): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $merchant->update(['status' => $validated['status']]);

        return back()->with('status', 'Merchant status updated.');
    }

    public function destroy(Merchant $merchant): RedirectResponse
    {
        DB::transaction(function () use ($merchant): void {
            $merchant->update(['status' => 'suspended']);
            $merchant->delete();
        });

        return redirect()
            ->route('admin.merchants.index')
            ->with('status', 'Merchant deactivated. Financial records and wallets were retained.');
    }

    public function restore(int $merchantId): RedirectResponse
    {
        $merchant = Merchant::withTrashed()->findOrFail($merchantId);

        if (! $merchant->trashed()) {
            throw ValidationException::withMessages([
                'merchant' => 'This merchant is not deleted.',
            ]);
        }

        $merchant->restore();

        return redirect()
            ->route('admin.merchants.show', $merchant)
            ->with('status', 'Merchant restored in suspended status. Activate it to allow sign-in.');
    }

    public function sendPasswordResetLink(
        Merchant $merchant,
        MerchantPasswordResetService $passwordResetService,
    ): RedirectResponse
    {
        $merchantUser = $merchant->merchantUsers()->first();

        if (! $merchantUser) {
            throw ValidationException::withMessages([
                'email' => 'Assign a merchant login before sending a password reset link.',
            ]);
        }

        $status = $passwordResetService->sendLink($merchantUser->email);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => 'The password reset link could not be sent. Check the mail configuration.',
            ]);
        }

        return back()->with('status', 'Password reset link sent to the merchant login email.');
    }
}
