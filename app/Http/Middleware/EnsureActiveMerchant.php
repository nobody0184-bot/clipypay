<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('merchant');
        $merchant = $user?->merchant()->withTrashed()->first();

        if (! $merchant || $merchant->trashed() || $merchant->status !== 'active') {
            Auth::guard('merchant')->logout();

            return redirect()
                ->route('merchant.login')
                ->withErrors(['email' => 'This merchant account is unavailable.']);
        }

        $request->attributes->set('currentMerchant', $merchant);

        return $next($request);
    }
}
