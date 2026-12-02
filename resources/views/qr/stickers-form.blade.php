<x-app-layout :title="__('nav.stickers')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.stickers') }}</h1></x-slot>

    <form method="POST" action="{{ route('qr.stickers.print') }}" target="_blank" class="max-w-xl bg-white p-6 rounded-lg shadow-sm space-y-4">
        @csrf
        <p class="text-gray-700">{{ __('qr.stickers.intro') }}</p>
        <div>
            <label for="grade" class="block text-sm font-medium text-gray-700">{{ __('students.fields.grade') }}</label>
            <select id="grade" name="grade" class="mt-1 w-full rounded-md border-gray-300">
                <option value="">{{ __('qr.stickers.all_grades') }}</option>
                @foreach ($grades as $g)<option value="{{ $g->grade_name }}">{{ $g->grade_name }} ({{ trans_choice('qr.stickers.students', $g->n, ['count' => $g->n]) }})</option>@endforeach
            </select>
        </div>
        <div class="rounded-md bg-amber-50 border border-amber-200 p-3 text-sm text-amber-900">{{ __('qr.stickers.warning') }}</div>
        <label class="flex items-start gap-2">
            <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-gray-300 text-emerald-600">
            <span class="text-sm">{{ __('qr.stickers.confirm_label') }}</span>
        </label>
        <x-input-error :messages="$errors->get('confirm')" />
        <x-primary-button>{{ __('qr.stickers.generate') }}</x-primary-button>
    </form>
</x-app-layout>
