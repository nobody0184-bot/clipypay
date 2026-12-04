<?php

namespace App\Http\Controllers;

use App\Models\MerchantUser;
use App\Services\Auth\MerchantPasswordResetService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class MerchantPasswordResetController extends Controller
{
    public function requestForm(MerchantPasswordResetService $passwordResetService): View
    {
        return view('auth.merchant-forgot-password', [
            'resetDeliveryConfigured' => $passwordResetService->deliveryConfigured(),
        ]);
    }

    public function sendResetLink(
        Request $request,
        MerchantPasswordResetService $passwordResetService,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = strtolower(trim($validated['email']));

        $passwordResetService->sendLink($email);

        return back()->with(
            'status',
            'If an active merchant account uses that email, a password reset link has been sent.',
        );
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.merchant-reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $validated['email'] = strtolower(trim($validated['email']));

        $status = Password::broker('merchant-users')->reset(
            $validated,
            function (MerchantUser $merchantUser, string $password): void {
                $merchantUser->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($merchantUser));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors([
                'email' => 'The reset link is invalid or expired. Request a new one.',
            ]);
        }

        return redirect()
            ->route('merchant.login')
            ->with('status', 'Your password has been reset. You can now sign in.');
    }
}
