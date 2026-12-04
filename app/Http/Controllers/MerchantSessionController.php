<?php

namespace App\Http\Controllers;

use App\Models\MerchantUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MerchantSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $merchantUser = Auth::guard('merchant')->user();

        if ($merchantUser && $this->canAccess($merchantUser)) {
            return redirect()->route('merchant.dashboard');
        }

        if ($merchantUser) {
            Auth::guard('merchant')->logout();
        }

        return view('auth.merchant-login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $credentials = [
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
        ];

        if (! Auth::guard('merchant')->attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'The supplied merchant credentials are invalid.'])
                ->onlyInput('email');
        }

        $merchantUser = Auth::guard('merchant')->user();

        if (! $merchantUser instanceof MerchantUser || ! $this->canAccess($merchantUser)) {
            Auth::guard('merchant')->logout();

            return back()
                ->withErrors(['email' => 'This merchant account is unavailable.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('merchant.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('merchant')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('merchant.login');
    }

    private function canAccess(MerchantUser $merchantUser): bool
    {
        $merchant = $merchantUser->merchant()->withTrashed()->first();

        return $merchant !== null && ! $merchant->trashed() && $merchant->status === 'active';
    }
}
