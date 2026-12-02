<x-app-layout :title="__('nav.students')">
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ __('nav.students') }}</h1>
        @can('students.manage')
            <div class="flex gap-2">
            <a href="{{ route('students.import') }}" class="inline-flex items-center rounded-md bg-white border px-4 py-2 text-sm">{{ __('import.title') }}</a>
            <a href="{{ route('students.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-600">{{ __('students.new') }}</a>
            </div>
        @endcan
    </x-slot>

    <form method="GET" class="mb-4 grid gap-3 sm:grid-cols-4 bg-white p-4 rounded-lg shadow-sm">
        <div class="sm:col-span-2">
            <label for="q" class="block text-sm font-medium text-gray-700">{{ __('students.search') }}</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('students.search_placeholder') }}" class="mt-1 w-full rounded-md border-gray-300">
        </div>
        <div>
            <label for="grade" class="block text-sm font-medium text-gray-700">{{ __('students.fields.grade') }}</label>
            <select id="grade" name="grade" class="mt-1 w-full rounded-md border-gray-300">
                <option value="">{{ __('students.all_grades') }}</option>
                @foreach ($grades as $g)<option value="{{ $g }}" @selected(($filters['grade'] ?? '') === $g)>{{ $g }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="balance" class="block text-sm font-medium text-gray-700">{{ __('students.fields.balance') }}</label>
            <select id="balance" name="balance" class="mt-1 w-full rounded-md border-gray-300">
                @foreach (['all', 'low', 'zero'] as $opt)<option value="{{ $opt }}" @selected(($filters['balance'] ?? 'all') === $opt)>{{ __('students.balance_filter.'.$opt) }}</option>@endforeach
            </select>
        </div>
        <div class="sm:col-span-4 flex gap-2">
            <button class="rounded-md bg-gray-800 px-4 py-2 text-sm text-white">{{ __('students.filter') }}</button>
            <a href="{{ route('students.index') }}" class="rounded-md px-4 py-2 text-sm text-gray-600 hover:bg-gray-100">{{ __('students.clear') }}</a>
        </div>
    </form>

    @canany(['qr_tokens.print', 'qr_tokens.manage'])
        <form id="selection" method="GET" action="{{ route('qr.stickers') }}" class="mb-3 flex flex-wrap gap-2 print:hidden">
            @can('qr_tokens.print')
                <button class="rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">{{ __('students.selection.print') }}</button>
            @endcan
            @can('qr_tokens.manage')
                <button formaction="{{ route('qr.reissue') }}" class="rounded-md bg-white border border-red-300 px-3 py-2 text-sm text-red-700">{{ __('students.selection.reissue') }}</button>
            @endcan
        </form>
    @endcanany

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <table class="hidden md:table min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-500">
                <tr>
                    @canany(['qr_tokens.print', 'qr_tokens.manage'])
                        <th class="px-4 py-3"><input type="checkbox" aria-label="{{ __('students.selection.all') }}" class="rounded border-gray-300"
                            onclick="document.querySelectorAll('input[form=selection]').forEach(c => c.checked = this.checked)"></th>
                    @endcanany
                    <th class="px-4 py-3">{{ __('students.fields.code') }}</th>
                    <th class="px-4 py-3">{{ __('students.fields.name') }}</th>
                    <th class="px-4 py-3">{{ __('students.fields.grade') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('students.fields.balance') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($students as $s)
                    <tr class="hover:bg-gray-50">
                        @canany(['qr_tokens.print', 'qr_tokens.manage'])
                            <td class="px-4 py-2"><input type="checkbox" form="selection" name="students[]" value="{{ $s->id }}" aria-label="{{ $s->full_name }}" class="rounded border-gray-300"></td>
                        @endcanany
                        <td class="px-4 py-2 font-mono text-sm">{{ $s->student_code }}</td>
                        <td class="px-4 py-2"><a href="{{ route('students.show', $s) }}" class="font-medium text-emerald-800 hover:underline">{{ $s->full_name }}</a>
                            @unless ($s->active)<span class="ml-2 text-xs text-gray-500">{{ __('students.inactive') }}</span>@endunless</td>
                        <td class="px-4 py-2">{{ $s->grade_name }}</td>
                        <td class="px-4 py-2 text-right"><x-balance-badge :units="(int) $s->balance_units" :low="(bool) $s->is_low_balance" /></td>
                        <td class="px-4 py-2 text-right">
                            @can('qr_tokens.print')<a href="{{ route('qr.stickers', ['students' => [$s->id]]) }}" class="mr-3 text-sm text-gray-700 hover:underline">{{ __('students.qr.column') }}</a>@endcan
                            @can('top_ups.cash')<a href="{{ route('top-ups.create', ['student' => $s->id]) }}" class="text-sm text-emerald-700 hover:underline">{{ __('students.top_up') }}</a>@endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">{{ __('students.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <ul class="md:hidden divide-y">
            @foreach ($students as $s)
                <li class="p-4 flex items-center justify-between">
                    <a href="{{ route('students.show', $s) }}"><div class="font-medium">{{ $s->full_name }}</div><div class="text-sm text-gray-500">{{ $s->grade_name }} · {{ $s->student_code }}</div></a>
                    <x-balance-badge :units="(int) $s->balance_units" :low="(bool) $s->is_low_balance" />
                </li>
            @endforeach
        </ul>
    </div>
    <div class="mt-4">{{ $students->links() }}</div>
</x-app-layout>
