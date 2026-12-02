<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 flex items-center justify-center p-6">
    <main class="max-w-xl text-center space-y-3">
        <h1 class="text-3xl font-semibold">{{ __('app.name') }}</h1>
        <p>{{ __('app.tagline') }}</p>
        <p class="text-sm text-gray-600">{{ __('app.phase') }}</p>
        <p class="text-xs text-gray-500">{{ __('app.license') }}</p>
    </main>
</body>
</html>
