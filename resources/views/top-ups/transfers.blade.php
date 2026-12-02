<x-app-layout :title="__('top_ups.transfer.title')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('top_ups.transfer.title') }}</h1></x-slot>

    <p class="mb-4 max-w-3xl text-gray-700">{{ __('top_ups.transfer.intro') }}</p>

    <div class="space-y-4">
        @forelse ($topUps as $t)
            <article class="bg-white rounded-lg shadow-sm p-5 grid gap-4 md:grid-cols-3" x-data="{ rejecting: false }">
                <div class="md:col-span-2">
                    <div class="flex flex-wrap items-baseline gap-x-3">
                        <a href="{{ route('top-ups.receipt', $t) }}" class="font-mono text-emerald-800 hover:underline">#{{ str_pad((string) $t->id, 6, '0', STR_PAD_LEFT) }}</a>
                        <span class="font-semibold">{{ $t->first_names }} {{ $t->last_names }}</span>
                        <span class="text-sm text-gray-500">{{ $t->grade_name }} · {{ $t->student_code }}</span>
                    </div>
                    <dl class="mt-2 grid grid-cols-2 gap-y-1 text-sm">
                        <dt class="text-gray-500">{{ __('top_ups.transfer.reference') }}</dt><dd class="font-mono font-semibold">{{ $t->transfer_reference }}</dd>
                        <dt class="text-gray-500">{{ __('top_ups.total') }}</dt>
                        <dd class="font-semibold">{{ \App\Support\Money::format((int) $t->total_amount_minor, $t->currency_code) }} · {{ trans_choice('students.meals', (int) $t->quantity_units, ['count' => (int) $t->quantity_units]) }}</dd>
                        <dt class="text-gray-500">{{ __('top_ups.transfer.waiting') }}</dt><dd>{{ \App\Support\SchoolTime::format($t->created_at) }}</dd>
                        @if ($t->notes)<dt class="text-gray-500">{{ __('top_ups.fields.notes') }}</dt><dd>{{ $t->notes }}</dd>@endif
                        <dt class="text-gray-500">{{ __('top_ups.transfer.receipt') }}</dt>
                        <dd>@if ($t->receipt_path)<a href="{{ route('top-ups.transfer-receipt', $t) }}" target="_blank" class="text-emerald-700 underline">{{ __('top_ups.transfer.view_receipt') }}</a>@else<span class="text-gray-400">{{ __('top_ups.transfer.no_receipt') }}</span>@endif</dd>
                    </dl>
                </div>
                <div class="space-y-2">
                    <form method="POST" action="{{ route('top-ups.approve', $t) }}">@csrf
                        <button class="w-full rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-600">{{ __('top_ups.transfer.approve') }}</button>
                    </form>
                    <button type="button" x-show="!rejecting" @click="rejecting = true" class="w-full rounded-md bg-white border border-red-300 px-4 py-2 text-sm text-red-700">{{ __('top_ups.transfer.reject') }}</button>
                    <form method="POST" action="{{ route('top-ups.reject', $t) }}" x-show="rejecting" x-cloak class="space-y-2">@csrf
                        <label for="reason-{{ $t->id }}" class="sr-only">{{ __('top_ups.transfer.rejection_reason') }}</label>
                        <input id="reason-{{ $t->id }}" name="rejection_reason" required minlength="5" maxlength="300" placeholder="{{ __('top_ups.transfer.rejection_reason') }}" class="w-full rounded-md border-gray-300 text-sm">
                        <button class="w-full rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white">{{ __('top_ups.transfer.reject') }}</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="bg-white rounded-lg shadow-sm p-6 text-center text-gray-500">{{ __('top_ups.transfer.none') }}</p>
        @endforelse
        <x-input-error :messages="$errors->get('rejection_reason')" />
    </div>
</x-app-layout>
