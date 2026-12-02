<x-app-layout :title="__('nav.settings')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.settings') }}</h1></x-slot>
    @include('settings.tabs')
    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('settings.prices.store') }}" class="bg-white rounded-lg shadow-sm p-6 space-y-4 h-fit" autocomplete="off">
            @csrf
            <h2 class="font-semibold">{{ __('settings.new_price') }}</h2>
            <div>
                <x-input-label for="price" :value="__('settings.price').' ('.$school->currency_code.')'" />
                <x-text-input id="price" name="price" class="mt-1 w-full" :value="old('price')" required placeholder="12.500" />
                <x-input-error :messages="$errors->get('price')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="valid_from" :value="__('settings.valid_from')" />
                <x-text-input id="valid_from" name="valid_from" type="date" class="mt-1 w-full" :value="old('valid_from')" required />
            </div>
            <p class="text-xs text-gray-500">{{ __('settings.price_note') }}</p>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>
        <div class="lg:col-span-2 bg-white rounded-lg shadow-sm overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr>
                    <th class="px-4 py-2">{{ __('settings.price') }}</th><th class="px-4 py-2">{{ __('settings.valid_from') }}</th><th class="px-4 py-2">{{ __('settings.valid_until') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($prices as $p)
                        <tr>
                            <td class="px-4 py-2 font-semibold">{{ \App\Support\Money::format((int) $p->price_minor, $p->currency_code) }}</td>
                            <td class="px-4 py-2">{{ \App\Support\SchoolTime::formatDate($p->valid_from) }}</td>
                            <td class="px-4 py-2">{{ $p->valid_until ? \App\Support\SchoolTime::formatDate($p->valid_until) : __('settings.open_ended') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
