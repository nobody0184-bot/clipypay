<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0D1117">
    <title>@yield('title', 'Dashboard') · ClipyPay</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ sidebarOpen: false, sidebarCollapsed: false }" class="min-h-screen bg-canvas text-primary antialiased">
    <a href="#main-content" class="skip-link">Skip to content</a>
    <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 lg:hidden" @click="sidebarOpen = false" aria-hidden="true"></div>

    <x-sidebar />

    <div class="min-h-screen transition-[padding] duration-200 lg:pl-[264px]" :class="{ 'lg:!pl-[84px]': sidebarCollapsed }">
        <header class="sticky top-0 z-30 flex h-[72px] items-center justify-between border-b border-line bg-canvas/95 px-4 backdrop-blur-md sm:px-7 lg:px-9">
            <div class="flex items-center gap-3">
                <button type="button" class="icon-button lg:hidden" @click="sidebarOpen = true" aria-label="Open navigation">
                    <x-icon name="menu" class="h-5 w-5" />
                </button>
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-[.13em] text-muted">Workspace / <span class="text-brand">Overview</span></p>
                    <h1 class="mt-0.5 text-sm font-semibold text-primary">@yield('heading', 'Dashboard')</h1>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-4">
                <span class="hidden items-center gap-2 rounded-full border border-line bg-panel px-3 py-1.5 text-xs text-secondary sm:inline-flex">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#f0b90b]"></span>
                    BSC Testnet
                </span>
                <span class="hidden h-7 w-px bg-line sm:block"></span>
                @auth('admin')
                    <span class="hidden max-w-36 truncate text-xs font-medium text-primary sm:block">{{ auth('admin')->user()->name }}</span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="button-secondary min-h-0 px-2.5 py-1.5">Sign out</button>
                    </form>
                @else
                    <a href="{{ route('admin.login') }}" class="button-secondary min-h-0 px-2.5 py-1.5">Admin sign in</a>
                @endauth
            </div>
        </header>

        <main id="main-content" class="mx-auto max-w-[1600px] px-4 py-6 sm:px-7 sm:py-8 lg:px-9">
            @yield('content')
        </main>
        <footer class="mx-auto flex max-w-[1600px] flex-col gap-1 border-t border-line px-4 py-5 text-[11px] text-muted sm:flex-row sm:items-center sm:justify-between sm:px-7 lg:px-9">
            <span>ClipyPay · BSC Testnet · USDT BEP20</span>
            <span>Never share a private key with this dashboard.</span>
        </footer>
    </div>
</body>
</html>
