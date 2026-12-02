<x-app-layout :title="__('qr.reissue.title')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('qr.reissue.title') }}</h1></x-slot>

    <form method="POST" action="{{ route('qr.reissue.store') }}" class="max-w-2xl bg-white p-6 rounded-lg shadow-sm space-y-4">
        @csrf
        <div class="rounded-md bg-red-50 border border-red-200 p-3 text-sm text-red-900">{{ __('qr.reissue.intro') }}</div>

        <div>
            <p class="font-medium text-gray-900">{{ __('qr.reissue.stops_working') }}</p>
            <ul class="mt-1 max-h-64 overflow-y-auto text-sm text-gray-700 list-disc pl-5">
                @foreach ($students as $s)
                    @php($t = $active->get($s->id))
                    <li>{{ $s->full_name }} · {{ $s->grade_name }} · {{ $s->student_code }} ·
                        @if ($t){{ __('qr.reissue.ending', ['hint' => $t->hint, 'date' => \App\Support\SchoolTime::format($t->issued_at)]) }}@if ($t->token === null) ({{ __('qr.reissue.not_reprintable') }})@endif
                        @else{{ __('qr.reissue.no_active') }}@endif
                    </li>
                @endforeach
            </ul>
        </div>

        @if ($grade)
            <input type="hidden" name="grade" value="{{ $grade }}">
        @else
            @foreach ($students as $s)<input type="hidden" name="students[]" value="{{ $s->id }}">@endforeach
        @endif

        <div>
            <label for="reason" class="block text-sm font-medium text-gray-700">{{ __('qr.reissue.reason') }}</label>
            <input id="reason" name="reason" required minlength="5" maxlength="150" value="{{ old('reason') }}" class="mt-1 w-full rounded-md border-gray-300">
            <x-input-error :messages="$errors->get('reason')" />
        </div>
        <label class="flex items-start gap-2">
            <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-gray-300 text-red-600">
            <span class="text-sm">{{ __('qr.reissue.confirm_label') }}</span>
        </label>
        <x-input-error :messages="$errors->get('confirm')" />
        @if ($grade)
            <div>
                <label for="confirm_grade" class="block text-sm font-medium text-gray-700">{{ __('qr.reissue.confirm_grade_label') }}</label>
                <p class="text-xs text-gray-500">{{ __('qr.reissue.confirm_grade_help', ['grade' => $grade]) }}</p>
                <input id="confirm_grade" name="confirm_grade" required autocomplete="off" class="mt-1 w-full rounded-md border-gray-300">
                <x-input-error :messages="$errors->get('confirm_grade')" />
            </div>
        @endif
        <button class="rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-500">{{ __('qr.reissue.submit') }}</button>
    </form>
</x-app-layout>
