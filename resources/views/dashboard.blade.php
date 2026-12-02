@php($school = app(\App\Support\CurrentSchool::class)->get())
<x-app-layout :title="__('nav.dashboard')">
    <x-slot name="header">
        <div>
            <h1 class="font-semibold text-xl text-gray-800">{{ __('nav.dashboard') }}</h1>
            <p class="text-sm text-gray-500">{{ $school->name }} · {{ \App\Support\SchoolTime::formatDate(\App\Support\SchoolTime::today()) }}</p>
        </div>
        <div class="flex gap-2">
            @can('pos.access')<a href="{{ route('pos.index') }}" class="rounded-md bg-gray-800 px-4 py-2 text-sm text-white">{{ __('nav.pos') }}</a>@endcan
            @can('top_ups.cash')<a href="{{ route('top-ups.create') }}" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">{{ __('top_ups.new') }}</a>@endcan
        </div>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card :label="__('dashboard.meals_today')" :value="$mealsToday" data-testid="meals-today" />
        <x-stat-card :label="__('dashboard.meals_week')" :value="$mealsWeek" />
        <x-stat-card :label="__('dashboard.income_today')" :value="\App\Support\Money::format($incomeToday, $school->currency_code)" />
        <x-stat-card :label="__('dashboard.low_balance')" :value="$outstanding->low" :hint="trans_choice('dashboard.at_zero', (int) $outstanding->zero, ['count' => (int) $outstanding->zero])" tone="amber" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2 bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-semibold text-gray-800">{{ __('dashboard.meals_per_day') }}</h2>
            <div class="mt-4 h-64">
                <canvas x-data x-init="renderBarChart($el, @js($chart['labels']), @js($chart['values']), @js(__('dashboard.meals')))"
                        role="img" aria-label="{{ __('dashboard.meals_per_day') }}"></canvas>
            </div>
        </section>

        <section class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-semibold text-gray-800">{{ __('dashboard.top_ups_today') }}</h2>
            <ul class="mt-3 space-y-3">
                @forelse ($topUpsToday as $row)
                    <li class="flex items-center justify-between">
                        <div><div class="font-medium">{{ __('app.top_up_channels.'.$row->channel) }}</div>
                            <div class="text-sm text-gray-500">{{ trans_choice('dashboard.top_up_count', (int) $row->n, ['count' => (int) $row->n]) }} · {{ trans_choice('students.meals', (int) $row->units, ['count' => (int) $row->units]) }}</div></div>
                        <div class="font-semibold tabular-nums">{{ \App\Support\Money::format((int) $row->amount, $row->currency_code) }}</div>
                    </li>
                @empty
                    <li class="text-gray-500">{{ __('dashboard.no_top_ups') }}</li>
                @endforelse
            </ul>
            <div class="mt-5 border-t pt-4 text-sm text-gray-600">
                <div class="flex justify-between"><span>{{ __('dashboard.prepaid_meals') }}</span><span class="font-semibold">{{ (int) $outstanding->units }}</span></div>
                @if ($price)
                    <div class="flex justify-between mt-1"><span>{{ __('dashboard.prepaid_value') }}</span><span class="font-semibold">{{ \App\Support\Money::format((int) $outstanding->units * (int) $price->price_minor, $price->currency_code) }}</span></div>
                    <div class="flex justify-between mt-1"><span>{{ __('dashboard.meal_price') }}</span><span>{{ \App\Support\Money::format((int) $price->price_minor, $price->currency_code) }}</span></div>
                @endif
            </div>
        </section>
    </div>

    <section class="mt-6 bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 pt-5">
            <h2 class="font-semibold text-gray-800">{{ __('dashboard.low_balance_list') }}</h2>
            @can('students.view')<a href="{{ route('students.index', ['balance' => 'low']) }}" class="text-sm text-emerald-700 hover:underline">{{ __('dashboard.see_all') }}</a>@endcan
        </div>
        <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
            <tbody class="divide-y divide-gray-100">
                @forelse ($lowList as $s)
                    <tr>
                        <td class="px-5 py-2"><a href="{{ route('students.show', $s->id) }}" class="font-medium text-gray-900 hover:underline">{{ $s->name }}</a>
                            <span class="text-gray-500">· {{ $s->grade_name }} · {{ $s->student_code }}</span></td>
                        <td class="px-5 py-2 text-right"><x-balance-badge :units="(int) $s->balance_units" :low="true" /></td>
                        <td class="px-5 py-2 text-right">@can('top_ups.cash')<a href="{{ route('top-ups.create', ['student' => $s->id]) }}" class="rounded-md bg-emerald-700 px-3 py-1 text-white">{{ __('students.top_up') }}</a>@endcan</td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-4 text-gray-500">{{ __('dashboard.no_low_balance') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
