<x-app-layout :title="__('nav.portal')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('portal.title') }}</h1></x-slot>

    @if ($school->portal_welcome)
        <div class="mb-4 rounded-2xl border-l-4 border-accent-base bg-white p-4 text-gray-700 shadow-sm whitespace-pre-line">{{ $school->portal_welcome }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        @forelse ($students as $s)
            <article class="bg-white rounded-2xl shadow-sm p-5 border-t-4 {{ $s->is_low_balance ? 'border-amber-500' : 'border-brand-500' }}">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold">{{ $s->full_name }}</h2>
                        <p class="text-sm text-gray-500">{{ __('students.fields.grade') }} {{ $s->grade_name }} · {{ $s->student_code }}</p>
                    </div>
                    <x-balance-badge :units="(int) $s->balance_units" :low="(bool) $s->is_low_balance" />
                </div>
                @if ($s->is_low_balance)
                    <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ trans_choice('portal.low_alert', (int) $s->balance_units, ['count' => (int) $s->balance_units]) }}</p>
                @endif
                <div class="mt-4 flex gap-2">
                    <a href="{{ route('portal.buy', $s->id) }}" class="flex-1 text-center rounded-lg bg-brand-700 px-4 py-3 font-semibold text-white hover:bg-brand-600">{{ __('portal.buy') }}</a>
                    <a href="{{ route('portal.student', $s->id) }}" class="flex-1 text-center rounded-lg bg-gray-100 px-4 py-3 font-semibold text-gray-800">{{ __('portal.history') }}</a>
                </div>
            </article>
        @empty
            <p class="text-gray-600">{{ __('portal.no_students') }}</p>
        @endforelse
    </div>
    <p class="mt-6 text-sm text-gray-500">{{ __('portal.alert_info', ['count' => $school->low_balance_threshold_units]) }}</p>
    <x-school-contact :school="$school" class="mt-6 rounded-2xl bg-white p-4 shadow-sm" />
</x-app-layout>
