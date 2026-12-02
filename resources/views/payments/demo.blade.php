<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('payments.demo.title') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans">
    <div class="w-full max-w-sm bg-white rounded-2xl shadow-lg overflow-hidden">
        <div class="bg-slate-800 text-white px-5 py-4">
            <div class="text-xs uppercase tracking-widest text-slate-300">{{ __('payments.demo.badge') }}</div>
            <div class="text-lg font-semibold">{{ __('payments.demo.title') }}</div>
        </div>
        <div class="p-5 space-y-4">
            <p class="rounded-md bg-amber-50 border border-amber-200 p-3 text-sm text-amber-900">{{ __('payments.demo.notice') }}</p>
            <div class="text-center">
                <div class="text-sm text-gray-500">{{ __('payments.demo.amount') }}</div>
                <div class="text-3xl font-bold">{{ $amount }}</div>
                <div class="mt-1 text-xs text-gray-500">{{ __('portal.reference') }}: {{ $payment->reference }}</div>
            </div>
            @if ($payment->status === 'PENDING')
                <form method="POST" action="{{ route('payments.demo.decide', $payment->reference) }}" class="grid grid-cols-2 gap-3">
                    @csrf
                    <button name="decision" value="REJECTED" class="rounded-lg bg-gray-200 py-3 font-semibold text-gray-800">{{ __('payments.demo.reject') }}</button>
                    <button name="decision" value="APPROVED" class="rounded-lg bg-emerald-600 py-3 font-semibold text-white">{{ __('payments.demo.approve') }}</button>
                </form>
            @else
                <a href="{{ route('portal.payment', $payment->reference) }}" class="block text-center rounded-lg bg-slate-800 py-3 text-white">{{ __('portal.back') }}</a>
            @endif
        </div>
    </div>
</body>
</html>
