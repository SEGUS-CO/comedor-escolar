<x-app-layout :title="__('nav.reports')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.reports') }}</h1></x-slot>
    <form method="GET" class="mb-4 grid gap-3 sm:grid-cols-5 bg-white p-4 rounded-lg shadow-sm items-end">
        <div class="sm:col-span-2"><label for="type" class="block text-sm font-medium text-gray-700">{{ __('reports.type') }}</label>
            <select id="type" name="type" class="mt-1 w-full rounded-md border-gray-300">
                @foreach (\App\Services\Reports\ReportService::TYPES as $t)<option value="{{ $t }}" @selected($type === $t)>{{ __('reports.types.'.$t) }}</option>@endforeach
            </select></div>
        <div><label for="from" class="block text-sm font-medium text-gray-700">{{ __('reports.from') }}</label><input id="from" type="date" name="from" value="{{ $from }}" class="mt-1 w-full rounded-md border-gray-300"></div>
        <div><label for="to" class="block text-sm font-medium text-gray-700">{{ __('reports.to') }}</label><input id="to" type="date" name="to" value="{{ $to }}" class="mt-1 w-full rounded-md border-gray-300"></div>
        <div class="flex gap-2">
            <button class="rounded-md bg-gray-800 px-4 py-2 text-sm text-white">{{ __('reports.show') }}</button>
            @can('reports.export')<a href="{{ route('reports.export', ['type' => $type, 'from' => $from, 'to' => $to]) }}" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">{{ __('reports.excel') }}</a>@endcan
        </div>
    </form>
    <p class="mb-2 text-sm text-gray-600">{{ trans_choice('reports.rows', count($report['rows']), ['count' => count($report['rows'])]) }}@if (count($report['rows']) > count($preview)) · {{ __('reports.preview_note', ['count' => count($preview)]) }}@endif</p>
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr>
                @foreach ($report['columns'] as $key => $kind)<th class="px-3 py-2 {{ in_array($kind, ['int', 'money']) ? 'text-right' : '' }}">{{ __('reports.columns.'.$key) }}</th>@endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($preview as $row)
                    <tr>@foreach ($report['columns'] as $key => $kind)<td class="px-3 py-1.5 whitespace-nowrap {{ in_array($kind, ['int', 'money']) ? 'text-right tabular-nums' : '' }}">{{ $service->display($row[$key] ?? null, $kind) }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($report['columns']) }}" class="px-3 py-6 text-center text-gray-500">{{ __('reports.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
