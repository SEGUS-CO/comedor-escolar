<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans text-gray-900 antialiased">
    <div class="min-h-screen flex flex-col items-center justify-center px-4 py-10 bg-gradient-to-br from-emerald-50 via-white to-emerald-100">
        <div class="flex flex-col items-center gap-3 text-center">
            <a href="/"><x-application-logo class="w-20 h-20 drop-shadow" /></a>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('app.name') }}</h1>
            <p class="text-sm text-gray-600 max-w-sm">{{ __('app.tagline') }}</p>
        </div>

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
