@php($merchantUser = isset($merchant) ? $merchant->merchantUsers->first() : null)
<form method="POST" action="{{ isset($merchant) ? route('admin.merchants.update', $merchant) : route('admin.merchants.store') }}" class="panel-card space-y-5 p-5 sm:p-6">
    @csrf
    @if (isset($merchant))
        @method('PUT')
    @endif

    <section aria-labelledby="merchant-details-heading">
        <h2 id="merchant-details-heading" class="text-sm font-semibold text-primary">Business details</h2>
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label for="name" class="mb-1.5 block text-xs font-medium text-secondary">Merchant name</label>
                <input id="name" name="name" value="{{ old('name', $merchant->name ?? '') }}" required maxlength="255" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('name')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="website" class="mb-1.5 block text-xs font-medium text-secondary">Website (optional)</label>
                <input id="website" name="website" type="url" value="{{ old('website', $merchant->website ?? '') }}" maxlength="255" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('website')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            @unless (isset($merchant))
                <div>
                    <label for="status" class="mb-1.5 block text-xs font-medium text-secondary">Account status</label>
                    <select id="status" name="status" required class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                        <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                        <option value="suspended" @selected(old('status') === 'suspended')>Suspended</option>
                    </select>
                    @error('status')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
                </div>
            @endunless
        </div>
    </section>

    <section class="border-t border-line pt-5" aria-labelledby="merchant-login-heading">
        <h2 id="merchant-login-heading" class="text-sm font-semibold text-primary">Merchant login</h2>
        <p class="mt-1 text-[11px] leading-5 text-muted">The password is hashed before storage and is never shown again.</p>
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label for="login_name" class="mb-1.5 block text-xs font-medium text-secondary">Account name</label>
                <input id="login_name" name="login_name" value="{{ old('login_name', $merchantUser?->name ?? '') }}" required maxlength="255" autocomplete="name" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('login_name')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="email" class="mb-1.5 block text-xs font-medium text-secondary">Login email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $merchantUser?->email ?? '') }}" required maxlength="255" autocomplete="email" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('email')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-secondary">
                    {{ isset($merchant) && $merchantUser ? 'New password (optional)' : 'Initial password' }}
                </label>
                <input id="password" name="password" type="password" @unless(isset($merchant) && $merchantUser) required @endunless minlength="12" autocomplete="new-password" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                <p class="mt-1 text-[10px] text-muted">Use at least 12 characters. Leave blank when keeping the current password.</p>
                @error('password')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-xs font-medium text-secondary">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" @unless(isset($merchant) && $merchantUser) required @endunless minlength="12" autocomplete="new-password" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
            </div>
        </div>
    </section>

    <div class="flex flex-wrap gap-2 border-t border-line pt-5">
        <button type="submit" class="button-secondary border-brand/40 text-brand hover:border-brand">
            {{ isset($merchant) ? 'Save changes' : 'Create merchant' }}
        </button>
        <a href="{{ isset($merchant) ? route('admin.merchants.show', $merchant) : route('admin.merchants.index') }}" class="button-secondary">Cancel</a>
    </div>
</form>
