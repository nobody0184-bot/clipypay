@php
    $groups = [
        [
            'label' => 'Workspace',
            'items' => [
                ['name' => 'Dashboard', 'icon' => 'grid', 'route' => 'admin.dashboard'],
                ['name' => 'Transactions', 'icon' => 'arrows', 'route' => 'sections.show', 'section' => 'transactions'],
                ['name' => 'Deposits', 'icon' => 'arrow-down', 'route' => 'deposits.index'],
                ['name' => 'Payouts', 'icon' => 'arrow-up', 'route' => 'sections.show', 'section' => 'payouts'],
                ['name' => 'Wallets', 'icon' => 'wallet', 'route' => 'wallets.index'],
                ['name' => 'Merchants', 'icon' => 'users', 'route' => 'admin.merchants.index'],
            ],
        ],
        [
            'label' => 'Developers',
            'items' => [
                ['name' => 'API keys', 'icon' => 'key', 'route' => 'sections.show', 'section' => 'api-keys'],
                ['name' => 'Webhooks', 'icon' => 'webhook', 'route' => 'sections.show', 'section' => 'webhooks'],
                ['name' => 'Analytics', 'icon' => 'chart', 'route' => 'sections.show', 'section' => 'analytics'],
            ],
        ],
        [
            'label' => 'Account',
            'items' => [
                ['name' => 'Security', 'icon' => 'shield', 'route' => 'sections.show', 'section' => 'security'],
                ['name' => 'Settings', 'icon' => 'settings', 'route' => 'sections.show', 'section' => 'settings'],
                ['name' => 'Support', 'icon' => 'support', 'route' => 'sections.show', 'section' => 'support'],
            ],
        ],
    ];
@endphp

<aside class="fixed inset-y-0 left-0 z-50 flex w-[264px] -translate-x-full flex-col border-r border-line bg-sidebar transition-all duration-200 lg:translate-x-0"
    :class="[
        sidebarOpen ? '!translate-x-0' : '',
        sidebarCollapsed ? 'lg:!w-[84px]' : ''
    ]"
    aria-label="Main navigation">
    <div class="flex h-[72px] shrink-0 items-center justify-between border-b border-line px-5">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 overflow-hidden" aria-label="ClipyPay admin dashboard">
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-[10px] bg-brand text-[#07241a]">
                <x-icon name="brand" class="h-[19px] w-[19px]" />
            </span>
            <span x-show="!sidebarCollapsed" x-transition.opacity class="whitespace-nowrap text-[17px] font-semibold tracking-[-.04em] text-primary">clipy<span class="text-brand">pay</span></span>
        </a>
        <button type="button" class="icon-button hidden lg:grid" @click="sidebarCollapsed = !sidebarCollapsed" :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'">
            <x-icon name="panel" class="h-[17px] w-[17px]" />
        </button>
        <button type="button" class="icon-button lg:hidden" @click="sidebarOpen = false" aria-label="Close navigation">
            <x-icon name="close" class="h-[17px] w-[17px]" />
        </button>
    </div>

    <div class="flex-1 overflow-y-auto px-3 pb-4 pt-5">
        @foreach ($groups as $group)
            <div class="mb-5">
                <p x-show="!sidebarCollapsed" class="mb-2 px-3 text-[10px] font-semibold uppercase tracking-[.14em] text-[#64736f]">{{ $group['label'] }}</p>
                <nav aria-label="{{ $group['label'] }}">
                    @foreach ($group['items'] as $item)
                        @php($active = $item['route'] === 'admin.dashboard' ? request()->routeIs('admin.dashboard') : ($item['route'] === 'sections.show' ? request()->route('section') === ($item['section'] ?? '') : request()->routeIs($item['route'])))
                        <a href="{{ $item['route'] === 'sections.show' ? route('sections.show', $item['section']) : route($item['route']) }}"
                           @click="sidebarOpen = false"
                           @class([
                               'nav-link group',
                               'nav-link-active' => $active,
                           ])
                           @if ($active) aria-current="page" @endif
                           :title="sidebarCollapsed ? @js($item['name']) : null">
                            <x-icon :name="$item['icon']" class="h-[17px] w-[17px] shrink-0" />
                            <span x-show="!sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">{{ $item['name'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>
        @endforeach
    </div>

    <div class="border-t border-line p-3">
        <div class="flex items-center gap-2.5 rounded-lg bg-[#151e26] p-2.5">
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full border border-line text-muted"><x-icon name="life" class="h-4 w-4" /></span>
            <span x-show="!sidebarCollapsed" class="min-w-0 flex-1">
                <span class="block text-[11px] font-medium text-primary">Need a hand?</span>
                <span class="block text-[10px] text-muted">Visit our help center</span>
            </span>
            <x-icon name="external" class="h-3.5 w-3.5 text-muted" x-show="!sidebarCollapsed" />
        </div>
        <p x-show="!sidebarCollapsed" class="px-2 pt-3 text-[10px] text-[#64736f]">v1.0.0 · Demo workspace</p>
    </div>
</aside>
