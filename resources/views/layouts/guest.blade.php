@php($branding = \App\Support\Branding::current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $branding->shortName ?? __('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.partials.brand-head')
</head>
<body class="font-sans text-gray-900 antialiased">
    @include('layouts.partials.demo-banner')
    <div class="min-h-screen flex flex-col items-center justify-center px-4 py-10 bg-gradient-to-br from-brand-50 via-white to-brand-100">
        <div class="flex flex-col items-center gap-3 text-center">
            <a href="/"><x-brand-logo :branding="$branding" class="h-24 w-auto max-w-[16rem] drop-shadow" /></a>
            <h1 class="text-2xl font-bold text-brand-900">{{ $branding->name ?? __('app.name') }}</h1>
            @if ($branding->motto)
                <p class="text-sm font-semibold text-accent-700">{{ $branding->motto }}</p>
            @endif
            <p class="text-sm text-gray-600 max-w-sm">{{ $branding->name ? __('app.name').' · '.__('app.tagline') : __('app.tagline') }}</p>
        </div>

        @if ($branding->loginMessage)
            <div class="w-full sm:max-w-md mt-6 rounded-xl border border-brand-200 bg-white/80 px-4 py-3 text-sm text-gray-700 whitespace-pre-line">{{ $branding->loginMessage }}</div>
        @endif

        <div class="w-full sm:max-w-md mt-6 px-6 py-6 bg-white shadow-lg rounded-2xl">
            {{ $slot }}
        </div>

        <div class="mt-6 flex items-center gap-3 text-xs text-gray-500">
            <x-locale-switcher />
            <span>{{ __('app.license') }}</span>
        </div>
    </div>
</body>
</html>
