<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0D1117">
    <title>@yield('title', 'Merchant') · ClipyPay</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ sidebarOpen: false }" class="min-h-screen bg-canvas text-primary antialiased">
    <a href="#main-content" class="skip-link">Skip to content</a>
    <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 lg:hidden" @click="sidebarOpen = false" aria-hidden="true"></div>
    <x-merchant-sidebar />
    <div class="min-h-screen transition-[padding] duration-200 lg:pl-[264px]">
        <header class="sticky top-0 z-30 flex h-[72px] items-center justify-between border-b border-line bg-canvas/95 px-4 backdrop-blur-md sm:px-7 lg:px-9">
            <div class="flex items-center gap-3">
                <button type="button" class="icon-button lg:hidden" @click="sidebarOpen = true" aria-label="Open navigation">
                    <x-icon name="menu" class="h-5 w-5" />
                </button>
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-[.13em] text-muted">Merchant workspace / <span class="text-brand">BSC Testnet</span></p>
                    <h1 class="mt-0.5 text-sm font-semibold text-primary">@yield('heading', 'Merchant dashboard')</h1>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="hidden max-w-36 truncate text-xs font-medium text-primary sm:block">{{ auth('merchant')->user()->name }}</span>
                <form method="POST" action="{{ route('merchant.logout') }}">
                    @csrf
                    <button type="submit" class="button-secondary min-h-0 px-2.5 py-1.5">Sign out</button>
                </form>
            </div>
        </header>
        <main id="main-content" class="mx-auto max-w-[1400px] px-4 py-6 sm:px-7 sm:py-8 lg:px-9">
            @yield('content')
        </main>
        <footer class="mx-auto flex max-w-[1400px] flex-col gap-1 border-t border-line px-4 py-5 text-[11px] text-muted sm:flex-row sm:items-center sm:justify-between sm:px-7 lg:px-9">
            <span>{{ auth('merchant')->user()->merchant->name }} · BSC Testnet · Chain ID 97</span>
            <span>Pending deposits are not spendable; withdrawals and payout signing are disabled.</span>
        </footer>
    </div>
</body>
</html>
