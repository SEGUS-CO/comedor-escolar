<x-app-layout :title="__('nav.settings')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.settings') }}</h1></x-slot>
    @include('settings.tabs')
    <form method="POST" action="{{ route('settings.payments.update') }}" class="max-w-3xl space-y-6">
        @csrf @method('PUT')

        <section class="bg-white rounded-lg shadow-sm p-6 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('settings.payments.fee_title') }}</h2>
            @foreach ([\App\Models\School::FEE_SCHOOL_ABSORBS, \App\Models\School::FEE_GUARDIAN_PAYS] as $mode)
                <label class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                    <input type="radio" name="gateway_fee_mode" value="{{ $mode }}" @checked(old('gateway_fee_mode', $school->gateway_fee_mode) === $mode) class="mt-1 text-emerald-600">
                    <span><span class="font-medium">{{ __('settings.payments.fee_modes.'.$mode) }}</span>
                        <span class="block text-sm text-gray-600">{{ __('settings.payments.fee_help.'.$mode) }}</span></span>
                </label>
            @endforeach
            <x-input-error :messages="$errors->get('gateway_fee_mode')" />
        </section>

        <section class="bg-white rounded-lg shadow-sm p-6 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('settings.payments.shortcuts_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('settings.payments.shortcuts_help') }}</p>
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase text-gray-500"><tr>
                    <th class="py-2 pr-2">{{ __('settings.payments.columns.label') }}</th>
                    <th class="py-2 pr-2">{{ __('settings.payments.columns.kind') }}</th>
                    <th class="py-2">{{ __('settings.payments.columns.units') }}</th>
                </tr></thead>
                <tbody>
                    @for ($i = 0; $i < $max; $i++)
                        @php($row = old('shortcuts.'.$i, $shortcuts[$i] ?? null) ?? [])
                        @php($kind = ($row['kind'] ?? 'UNITS') === \App\Services\TopUps\TopUpShortcuts::REST_OF_MONTH ? 'REST_OF_MONTH' : 'UNITS')
                        <tr>
                            <td class="py-1 pr-2"><input name="shortcuts[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" maxlength="40" aria-label="{{ __('settings.payments.columns.label') }}" class="w-full rounded-md border-gray-300 text-sm"></td>
                            <td class="py-1 pr-2">
                                <select name="shortcuts[{{ $i }}][kind]" aria-label="{{ __('settings.payments.columns.kind') }}" class="w-full rounded-md border-gray-300 text-sm">
                                    @foreach (['UNITS', 'REST_OF_MONTH'] as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('settings.payments.kinds.'.$k) }}</option>@endforeach
                                </select>
                            </td>
                            <td class="py-1"><input name="shortcuts[{{ $i }}][units]" type="number" min="1" max="1000" value="{{ $row['units'] ?? '' }}" aria-label="{{ __('settings.payments.columns.units') }}" class="w-28 rounded-md border-gray-300 text-sm"></td>
                        </tr>
                    @endfor
                </tbody>
            </table>
            @foreach ($errors->get('shortcuts.*') as $messages)<x-input-error :messages="$messages" />@endforeach
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="defaults" value="1" class="rounded border-gray-300"> {{ __('settings.payments.restore_defaults') }}</label>
            <div class="rounded-md bg-gray-50 p-3 text-sm">
                <span class="text-gray-500">{{ __('settings.payments.preview') }}</span>
                @foreach ($preview as $p)<span class="ml-2 inline-block rounded-full bg-gray-200 px-3 py-1">{{ $p['label'] }}</span>@endforeach
                <p class="mt-1 text-xs text-gray-500">{{ __('settings.payments.rest_of_month_note') }}</p>
            </div>
        </section>

        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </form>
</x-app-layout>
