@php
    $items = [
        ['name' => 'Dashboard', 'icon' => 'grid', 'route' => 'merchant.dashboard'],
        ['name' => 'Deposits', 'icon' => 'arrow-down', 'route' => 'merchant.deposits'],
        ['name' => 'Transactions', 'icon' => 'arrows', 'route' => 'merchant.transactions'],
        ['name' => 'Wallets', 'icon' => 'wallet', 'route' => 'merchant.wallets'],
        ['name' => 'API keys', 'icon' => 'key', 'route' => 'merchant.section', 'section' => 'api-keys'],
        ['name' => 'Webhooks', 'icon' => 'webhook', 'route' => 'merchant.section', 'section' => 'webhooks'],
        ['name' => 'Payment requests', 'icon' => 'plus', 'route' => 'merchant.payment-requests.index'],
        ['name' => 'Profile', 'icon' => 'settings', 'route' => 'merchant.profile'],
        ['name' => 'Security', 'icon' => 'shield', 'route' => 'merchant.security'],
    ];
@endphp

<aside class="fixed inset-y-0 left-0 z-50 flex w-[264px] -translate-x-full flex-col border-r border-line bg-sidebar transition-transform duration-200 lg:translate-x-0"
    :class="sidebarOpen ? '!translate-x-0' : ''" aria-label="Merchant navigation">
    <div class="flex h-[72px] shrink-0 items-center border-b border-line px-5">
        <a href="{{ route('merchant.dashboard') }}" class="flex items-center gap-2.5" aria-label="ClipyPay merchant dashboard">
            <span class="grid h-8 w-8 place-items-center rounded-[10px] bg-brand text-[#07241a]"><x-icon name="brand" class="h-[19px] w-[19px]" /></span>
            <span class="text-[17px] font-semibold tracking-[-.04em] text-primary">clipy<span class="text-brand">pay</span></span>
        </a>
    </div>
    <div class="flex-1 overflow-y-auto px-3 py-5">
        <p class="mb-2 px-3 text-[10px] font-semibold uppercase tracking-[.14em] text-[#64736f]">Merchant workspace</p>
        <nav aria-label="Merchant workspace">
            @foreach ($items as $item)
                @php($active = $item['route'] === 'merchant.section'
                    ? request()->routeIs($item['route']) && request()->route('section') === $item['section']
                    : ($item['route'] === 'merchant.payment-requests.index'
                        ? request()->routeIs('merchant.payment-requests.*')
                        : request()->routeIs($item['route'])))
                <a href="{{ $item['route'] === 'merchant.section' ? route($item['route'], $item['section']) : route($item['route']) }}"
                   @class(['nav-link group', 'nav-link-active' => $active])
                   @if ($active) aria-current="page" @endif>
                    <x-icon :name="$item['icon']" class="h-[17px] w-[17px] shrink-0" />
                    <span>{{ $item['name'] }}</span>
                </a>
            @endforeach
        </nav>
    </div>
    <div class="border-t border-line p-3">
        <div class="rounded-lg bg-[#151e26] p-3">
            <p class="truncate text-[11px] font-medium text-primary">{{ auth('merchant')->user()->merchant->name }}</p>
            <p class="mt-1 text-[10px] text-muted">Merchant account · BSC Testnet</p>
        </div>
    </div>
</aside>
