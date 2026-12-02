<x-app-layout :title="__('nav.settings')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.settings') }}</h1></x-slot>
    @include('settings.tabs')
    <form method="POST" action="{{ route('settings.regional.update') }}" class="max-w-2xl bg-white rounded-lg shadow-sm p-6 grid gap-4 sm:grid-cols-2">
        @csrf @method('PUT')
        <div>
            <x-input-label for="currency_code" :value="__('settings.regional_fields.currency_code')" />
            <select id="currency_code" name="currency_code" class="mt-1 w-full rounded-md border-gray-300" @disabled($locked)>
                @foreach ($currencies as $c)<option value="{{ $c->code }}" @selected(old('currency_code', $school->currency_code) === $c->code)>{{ $c->code }} · {{ $c->name }}</option>@endforeach
            </select>
            @if ($locked)
                <input type="hidden" name="currency_code" value="{{ $school->currency_code }}">
                <p class="mt-1 text-xs text-gray-500">{{ __('settings.currency_locked') }}</p>
            @endif
        </div>
        <div>
            <x-input-label for="default_locale" :value="__('settings.regional_fields.default_locale')" />
            <select id="default_locale" name="default_locale" class="mt-1 w-full rounded-md border-gray-300">
                @foreach (config('app.supported_locales') as $l)<option value="{{ $l }}" @selected(old('default_locale', $school->default_locale) === $l)>{{ __('nav.locales.'.$l) }}</option>@endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <x-input-label for="timezone" :value="__('settings.regional_fields.timezone')" />
            <select id="timezone" name="timezone" class="mt-1 w-full rounded-md border-gray-300">
                @foreach ($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', $school->timezone) === $tz)>{{ $tz }}</option>@endforeach
            </select>
            <x-input-error :messages="$errors->get('timezone')" class="mt-1" />
        </div>
        <div>
            <x-input-label for="low_balance_threshold_units" :value="__('settings.regional_fields.low_balance_threshold_units')" />
            <x-text-input id="low_balance_threshold_units" name="low_balance_threshold_units" type="number" min="0" class="mt-1 w-full" :value="old('low_balance_threshold_units', $school->low_balance_threshold_units)" />
        </div>
        <div>
            <x-input-label for="min_top_up_units" :value="__('settings.regional_fields.min_top_up_units')" />
            <x-text-input id="min_top_up_units" name="min_top_up_units" type="number" min="1" class="mt-1 w-full" :value="old('min_top_up_units', $school->min_top_up_units)" />
        </div>
        <div>
            <x-input-label for="service_starts_at" :value="__('settings.regional_fields.service_starts_at')" />
            <x-text-input id="service_starts_at" name="service_starts_at" type="time" class="mt-1 w-full" :value="old('service_starts_at', $school->service_starts_at ? substr($school->service_starts_at, 0, 5) : '')" />
        </div>
        <div>
            <x-input-label for="service_ends_at" :value="__('settings.regional_fields.service_ends_at')" />
            <x-text-input id="service_ends_at" name="service_ends_at" type="time" class="mt-1 w-full" :value="old('service_ends_at', $school->service_ends_at ? substr($school->service_ends_at, 0, 5) : '')" />
            <x-input-error :messages="$errors->get('service_ends_at')" class="mt-1" />
        </div>
        <div class="sm:col-span-2"><x-primary-button>{{ __('Save') }}</x-primary-button></div>
    </form>
</x-app-layout>
