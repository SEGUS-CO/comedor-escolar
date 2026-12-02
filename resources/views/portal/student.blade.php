<x-app-layout :title="$student->full_name">
    <x-slot name="header">
        <div>
            <h1 class="font-semibold text-xl text-gray-800">{{ $student->full_name }}</h1>
            <p class="text-sm text-gray-500">{{ __('students.fields.grade') }} {{ $student->grade_name }}</p>
        </div>
        <x-balance-badge class="text-lg" :units="(int) $student->balance_units" :low="(bool) $student->is_low_balance" />
    </x-slot>
    <a href="{{ route('portal.buy', $student->id) }}" class="mb-4 block text-center rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white sm:inline-block">{{ __('portal.buy') }}</a>
    <ul class="bg-white rounded-2xl shadow-sm divide-y">
        @forelse ($movements as $m)
            <li class="flex items-center justify-between px-4 py-3">
                <div>
                    <div class="font-medium">{{ __('app.movement_types.'.$m->movement_type) }}</div>
                    <div class="text-sm text-gray-500">{{ $m->displayDate() }}</div>
                </div>
                <div class="text-right">
                    <div class="font-semibold tabular-nums {{ $m->quantity_units < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $m->quantity_units > 0 ? '+' : '' }}{{ $m->quantity_units }}</div>
                    <div class="text-xs text-gray-500">{{ __('students.movement.balance') }}: {{ $m->balance_after_units }}</div>
                </div>
            </li>
        @empty
            <li class="px-4 py-6 text-gray-500">{{ __('students.no_movements') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $movements->links() }}</div>
</x-app-layout>
