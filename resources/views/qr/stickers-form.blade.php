<x-app-layout :title="__('nav.stickers')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.stickers') }}</h1></x-slot>

    <form method="POST" action="{{ route('qr.stickers.print') }}" target="_blank" class="max-w-xl bg-white p-6 rounded-lg shadow-sm space-y-4">
        @csrf
        <p class="text-gray-700">{{ __('qr.stickers.intro') }}</p>

        @if ($selected->isNotEmpty())
            <div>
                <p class="font-medium text-gray-900">{{ trans_choice('qr.stickers.selected', $selected->count(), ['count' => $selected->count()]) }}</p>
                <ul class="mt-1 max-h-48 overflow-y-auto text-sm text-gray-700 list-disc pl-5">
                    @foreach ($selected as $s)
                        <li>{{ $s->full_name }} · {{ $s->grade_name }} · {{ $s->student_code }}</li>
                        <input type="hidden" name="students[]" value="{{ $s->id }}">
                    @endforeach
                </ul>
            </div>
        @else
            <div>
                <label for="grade" class="block text-sm font-medium text-gray-700">{{ __('qr.stickers.by_grade') }}</label>
                <select id="grade" name="grade" class="mt-1 w-full rounded-md border-gray-300">
                    <option value="">{{ __('qr.stickers.all_grades') }}</option>
                    @foreach ($grades as $g)<option value="{{ $g->grade_name }}" @selected($grade === $g->grade_name)>{{ $g->grade_name }} ({{ trans_choice('qr.stickers.students', $g->n, ['count' => $g->n]) }})</option>@endforeach
                </select>
            </div>
        @endif

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700">{{ __('qr.stickers.start') }}</legend>
            <div class="mt-1 flex gap-3">
                <label class="text-sm">{{ __('qr.stickers.start_row') }}
                    <select name="start_row" class="ml-1 rounded-md border-gray-300">@for ($r = 1; $r <= $rows; $r++)<option>{{ $r }}</option>@endfor</select>
                </label>
                <label class="text-sm">{{ __('qr.stickers.start_column') }}
                    <select name="start_column" class="ml-1 rounded-md border-gray-300">@for ($c = 1; $c <= $columns; $c++)<option>{{ $c }}</option>@endfor</select>
                </label>
            </div>
            <p class="mt-1 text-xs text-gray-500">{{ __('qr.stickers.layout', ['columns' => $columns, 'rows' => $rows]) }}</p>
        </fieldset>

        <x-primary-button>{{ __('qr.stickers.generate') }}</x-primary-button>
    </form>

    @can('qr_tokens.manage')
        @if ($selected->isEmpty())
            <form method="GET" action="{{ route('qr.reissue') }}" class="mt-6 max-w-xl bg-white p-6 rounded-lg shadow-sm space-y-3 border border-red-100">
                <h2 class="font-semibold text-gray-900">{{ __('qr.reissue.title') }}</h2>
                <p class="text-sm text-gray-600">{{ __('qr.reissue.intro') }}</p>
                <label for="reissue_grade" class="sr-only">{{ __('students.fields.grade') }}</label>
                <select id="reissue_grade" name="grade" required class="w-full rounded-md border-gray-300">
                    @foreach ($grades as $g)<option value="{{ $g->grade_name }}">{{ $g->grade_name }} ({{ trans_choice('qr.stickers.students', $g->n, ['count' => $g->n]) }})</option>@endforeach
                </select>
                <button class="rounded-md bg-white border border-red-300 px-4 py-2 text-sm text-red-700 hover:bg-red-50">{{ __('qr.reissue.button') }}</button>
            </form>
        @endif
    @endcan
</x-app-layout>
