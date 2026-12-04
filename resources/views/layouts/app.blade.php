@php($branding = \App\Support\Branding::current())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $branding->shortName ?? __('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.partials.brand-head')
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900">
    <div class="min-h-screen">
        @include('layouts.partials.demo-banner')
        @include('layouts.navigation')

        @isset($header)
            <header class="bg-white shadow-sm print:hidden">
                <div class="max-w-7xl mx-auto py-5 px-4 sm:px-6 lg:px-8 flex flex-wrap items-center justify-between gap-3">
                    {{ $header }}
                </div>
            </header>
        @endisset

        <main class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
            @if (session('status_message'))
                <div class="mb-4 rounded-md bg-brand-50 border border-brand-200 px-4 py-3 text-brand-800 print:hidden" role="status">{{ session('status_message') }}</div>
            @endif
            @if (session('error_message'))
                <div class="mb-4 rounded-md bg-red-50 border border-red-200 px-4 py-3 text-red-800 print:hidden" role="alert">{{ session('error_message') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>
</body>
</html>
