@props(['label', 'value', 'caption', 'icon', 'accent' => false])
<article class="metric-card">
    <div class="flex items-center justify-between">
        <p class="text-xs font-medium text-secondary">{{ $label }}</p>
        <span @class(['metric-icon', 'metric-icon-accent' => $accent])><x-icon :name="$icon" class="h-[17px] w-[17px]" /></span>
    </div>
    <p class="mt-5 text-[25px] font-semibold tracking-[-.045em] text-primary sm:text-[27px]">{{ $value }}</p>
    <p class="mt-1.5 text-[11px] text-muted">{{ $caption }}</p>
</article>
