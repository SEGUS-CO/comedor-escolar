<x-app-layout :title="__('portal.buy')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('portal.buy_for', ['name' => $student->first_names]) }}</h1></x-slot>

    @if (! $gatewaySupported)
        <div class="rounded-lg bg-red-50 border border-red-200 p-4 text-red-800">{{ __('portal.gateway_unsupported') }}</div>
    @elseif (! $price)
        <div class="rounded-lg bg-red-50 border border-red-200 p-4 text-red-800">{{ __('errors.NO_ACTIVE_PRICE', ['date' => \App\Support\SchoolTime::formatDate(\App\Support\SchoolTime::today())]) }}</div>
    @else
        <form method="POST" action="{{ route('portal.pay', $student->id) }}" class="max-w-md bg-white rounded-2xl shadow-sm p-5 space-y-5"
              x-data="{ quantity: {{ (int) old('quantity', $shortcuts->first()['units'] ?? $school->min_top_up_units) }}, total: '—', fee: '—', charged: '—',
                        async quote() { const r = await fetch(@js(route('portal.quote', $student->id)) + '?quantity=' + (this.quantity || 0), { headers: { Accept: 'application/json' } });
                                        if (r.ok) { const d = await r.json(); this.total = d.total; this.fee = d.fee; this.charged = d.charged; } } }"
              x-init="quote()">
            @csrf
            <div>
                <div class="text-sm font-medium text-gray-700">{{ __('portal.how_many') }}</div>
                <div class="mt-2 grid grid-cols-4 gap-2">
                    @foreach ($shortcuts as $s)
                        <button type="button" @click="quantity = {{ $s['units'] }}; quote()" :class="quantity === {{ $s['units'] }} ? 'bg-emerald-700 text-white' : 'bg-gray-100'" class="rounded-lg px-2 py-3 text-sm font-semibold">{{ $s['label'] }}</button>
                    @endforeach
                </div>
                <label for="quantity" class="mt-3 block text-sm text-gray-600">{{ __('top_ups.custom_quantity') }}</label>
                <input id="quantity" name="quantity" type="number" min="{{ $school->min_top_up_units }}" max="1000" x-model.number="quantity" @input.debounce.250ms="quote()" class="mt-1 w-32 rounded-md border-gray-300">
                <p class="mt-1 text-xs text-gray-500">{{ trans_choice('portal.minimum', $school->min_top_up_units, ['count' => $school->min_top_up_units]) }}</p>
                <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
            </div>
            <dl class="space-y-1 text-sm">
                <div class="flex justify-between"><dt>{{ __('top_ups.unit_price') }}</dt><dd>{{ \App\Support\Money::format((int) $price->price_minor, $price->currency_code) }}</dd></div>
                @if ($school->gateway_fee_mode === \App\Models\School::FEE_GUARDIAN_PAYS)
                    <div class="flex justify-between"><dt>{{ __('portal.meals_total') }}</dt><dd x-text="total"></dd></div>
                    <div class="flex justify-between"><dt>{{ __('portal.fee_guardian') }}</dt><dd x-text="fee"></dd></div>
                    <div class="flex justify-between text-lg font-bold"><dt>{{ __('portal.to_pay') }}</dt><dd x-text="charged" data-testid="to-pay"></dd></div>
                @else
                    <div class="flex justify-between text-lg font-bold"><dt>{{ __('portal.to_pay') }}</dt><dd x-text="charged" data-testid="to-pay"></dd></div>
                    <div class="flex justify-between text-gray-500"><dt>{{ __('portal.fee') }}</dt><dd x-text="fee"></dd></div>
                @endif
            </dl>
            <p class="text-xs text-gray-500">{{ $school->gateway_fee_mode === \App\Models\School::FEE_GUARDIAN_PAYS ? __('portal.fee_note_guardian') : __('portal.fee_note') }}</p>
            <button class="w-full rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-600">{{ __('portal.pay', ['gateway' => __('portal.gateways.'.$gatewayCode)]) }}</button>
        </form>
    @endif
</x-app-layout>
