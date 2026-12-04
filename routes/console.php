<?php

use App\Services\Ledger\DepositReconciliationService;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('blockchain:scan-deposits')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::call(fn (DepositReconciliationService $reconciliation) => $reconciliation->reconcileConfirmed())
    ->everyFiveMinutes()
    ->name('blockchain:reconcile-deposits')
    ->withoutOverlapping(10);

Schedule::call(fn (PaymentRequestService $paymentRequests) => $paymentRequests->expireDueRequests())
    ->everyMinute()
    ->name('payment-requests:expire')
    ->withoutOverlapping(10);
