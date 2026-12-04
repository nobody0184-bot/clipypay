<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0D1117">
    <title>@yield('title', 'Sign in') · ClipyPay</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-primary antialiased">
    <a href="#main-content" class="skip-link">Skip to content</a>
    <main id="main-content" class="mx-auto flex min-h-screen max-w-5xl flex-col justify-center px-4 py-10 sm:px-7">
        <a href="/" class="mx-auto mb-6 flex items-center gap-2.5" aria-label="ClipyPay home">
            <span class="grid h-9 w-9 place-items-center rounded-[10px] bg-brand text-[#07241a]"><x-icon name="brand" class="h-5 w-5" /></span>
            <span class="text-xl font-semibold tracking-[-.04em] text-primary">clipy<span class="text-brand">pay</span></span>
        </a>
        @yield('content')
    </main>
</body>
</html>
