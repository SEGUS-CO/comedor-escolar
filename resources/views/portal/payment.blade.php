<x-app-layout :title="__('portal.payment_title')">
    <div class="max-w-md mx-auto bg-white rounded-2xl shadow-sm p-6 text-center">
        @php($ok = $topUp->status === 'APPROVED')
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full {{ $ok ? 'bg-emerald-100 text-emerald-700' : ($topUp->status === 'PENDING' ? 'bg-gray-100 text-gray-600' : 'bg-red-100 text-red-700') }} text-3xl" aria-hidden="true">{{ $ok ? '✓' : ($topUp->status === 'PENDING' ? '…' : '✕') }}</div>
        <h1 class="mt-4 text-2xl font-bold">{{ __('portal.payment_status.'.$topUp->status) }}</h1>
        <p class="mt-2 text-gray-600">{{ $student->full_name }} · {{ trans_choice('students.meals', (int) $topUp->quantity_units, ['count' => (int) $topUp->quantity_units]) }}</p>
        <p class="mt-1 text-lg font-semibold">{{ \App\Support\Money::format((int) $payment->amount_minor, $payment->currency_code) }}</p>
        <p class="mt-1 text-xs text-gray-500">{{ __('portal.reference') }}: {{ $payment->reference }}</p>
        <a href="{{ route('portal.index') }}" class="mt-6 inline-block rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">{{ __('portal.back') }}</a>
    </div>
</x-app-layout>
