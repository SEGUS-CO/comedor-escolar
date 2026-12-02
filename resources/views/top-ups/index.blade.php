<x-app-layout :title="__('nav.top_ups')">
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ __('nav.top_ups') }}</h1>
        <div class="flex gap-2">
        @can('top_ups.verify_transfers')<a href="{{ route('top-ups.transfers') }}" class="rounded-md bg-white border border-amber-300 px-4 py-2 text-sm text-amber-800">{{ __('top_ups.transfer.title') }}</a>@endcan
        @can('top_ups.cash')<a href="{{ route('top-ups.create') }}" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-600">{{ __('top_ups.new') }}</a>@endcan
        </div>
    </x-slot>
    <form method="GET" class="mb-4 flex flex-wrap gap-3 bg-white p-4 rounded-lg shadow-sm">
        <select name="status" aria-label="{{ __('top_ups.fields.status') }}" class="rounded-md border-gray-300">
            <option value="">{{ __('top_ups.all_statuses') }}</option>
            @foreach (['PENDING', 'APPROVED', 'REJECTED', 'VOIDED'] as $st)<option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ __('app.statuses.'.$st) }}</option>@endforeach
        </select>
        <select name="channel" aria-label="{{ __('top_ups.fields.channel') }}" class="rounded-md border-gray-300">
            <option value="">{{ __('top_ups.all_channels') }}</option>
            @foreach (['CASH', 'TRANSFER', 'GATEWAY'] as $ch)<option value="{{ $ch }}" @selected(($filters['channel'] ?? '') === $ch)>{{ __('app.top_up_channels.'.$ch) }}</option>@endforeach
        </select>
        <button class="rounded-md bg-gray-800 px-4 py-2 text-sm text-white">{{ __('students.filter') }}</button>
    </form>
    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr>
                <th class="px-4 py-2">#</th><th class="px-4 py-2">{{ __('students.movement.date') }}</th><th class="px-4 py-2">{{ __('top_ups.fields.student') }}</th>
                <th class="px-4 py-2">{{ __('top_ups.fields.channel') }}</th><th class="px-4 py-2 text-right">{{ __('top_ups.fields.quantity') }}</th>
                <th class="px-4 py-2 text-right">{{ __('top_ups.total') }}</th><th class="px-4 py-2">{{ __('top_ups.fields.status') }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($topUps as $t)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a class="text-emerald-800 hover:underline" href="{{ route('top-ups.receipt', $t) }}">{{ str_pad((string) $t->id, 6, '0', STR_PAD_LEFT) }}</a></td>
                        <td class="px-4 py-2 whitespace-nowrap">{{ \App\Support\SchoolTime::format($t->created_at) }}</td>
                        <td class="px-4 py-2">{{ $t->first_names }} {{ $t->last_names }} <span class="text-gray-500">· {{ $t->grade_name }}</span></td>
                        <td class="px-4 py-2">{{ __('app.top_up_channels.'.$t->channel) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $t->quantity_units }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ \App\Support\Money::format((int) $t->total_amount_minor, $t->currency_code) }}</td>
                        <td class="px-4 py-2">{{ __('app.statuses.'.$t->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">{{ __('top_ups.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $topUps->links() }}</div>
</x-app-layout>
