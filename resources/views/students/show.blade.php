<x-app-layout :title="$student->full_name">
    <x-slot name="header">
        <div>
            <h1 class="font-semibold text-2xl text-gray-900">{{ $student->full_name }}</h1>
            <p class="text-gray-500">{{ __('students.fields.grade') }} {{ $student->grade_name }} · {{ $student->student_code }}
                @unless ($student->active)· {{ __('students.inactive') }}@endunless</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('top_ups.cash')<a href="{{ route('top-ups.create', ['student' => $student->id]) }}" class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-600">{{ __('students.top_up') }}</a>@endcan
            @can('students.manage')<a href="{{ route('students.edit', $student) }}" class="rounded-md bg-white border px-4 py-2 text-sm">{{ __('students.edit') }}</a>@endcan
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <section class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold uppercase text-gray-500">{{ __('students.fields.balance') }}</h2>
                <div class="mt-2"><x-balance-badge class="text-2xl px-4 py-2" :units="(int) $student->balance_units" :low="(bool) $student->is_low_balance" /></div>
                @if ($student->is_low_balance)<p class="mt-2 text-sm text-amber-700">{{ __('students.low_balance_hint') }}</p>@endif
            </section>

            <section class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold uppercase text-gray-500">{{ __('students.qr.title') }}</h2>
                @if ($qr)
                    @if ($qr->token !== null)
                        @can('qr_tokens.print')
                            <div class="mt-3 text-center"><div class="inline-block">{!! app(\App\Services\Qr\QrTokenService::class)->svg($qr->token, 180) !!}</div></div>
                        @endcan
                    @endif
                    <p class="mt-2 text-gray-700">{{ __('students.qr.active', ['hint' => $qr->hint, 'date' => \App\Support\SchoolTime::format($qr->issued_at)]) }}</p>
                    @if ($qr->token === null)<p class="mt-2 text-sm text-amber-700">{{ __('students.qr.needs_reissue') }}</p>@endif
                @else
                    <p class="mt-2 text-gray-700">{{ __('students.qr.none') }}</p>
                @endif
                <div class="mt-4 space-y-3 print:hidden">
                    @can('qr_tokens.print')
                        @if (! $qr || $qr->token !== null)
                            <a href="{{ route('qr.stickers', ['students' => [$student->id]]) }}" class="inline-block rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">{{ __('students.qr.print') }}</a>
                        @endif
                    @endcan
                    @can('qr_tokens.manage')
                        @if (! $qr)
                            <form method="POST" action="{{ route('students.qr.issue', $student) }}">
                                @csrf
                                <button class="rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">{{ __('students.qr.issue') }}</button>
                            </form>
                        @else
                            <details class="rounded-md border border-red-200 p-3" @if ($errors->hasAny(['confirm', 'reason'])) open @endif>
                                <summary class="cursor-pointer text-sm font-medium text-red-700">{{ __('students.qr.reissue') }}</summary>
                                <form method="POST" action="{{ route('students.qr.issue', $student) }}" class="mt-3 space-y-2">
                                    @csrf
                                    <label for="reissue_reason" class="sr-only">{{ __('students.qr.reissue_reason') }}</label>
                                    <input id="reissue_reason" name="reason" required minlength="5" maxlength="150" placeholder="{{ __('students.qr.reissue_reason') }}" class="w-full rounded-md border-gray-300 text-sm">
                                    <label class="flex items-start gap-2 text-sm">
                                        <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-gray-300 text-red-600">
                                        <span>{{ __('students.qr.reissue_confirm', ['hint' => $qr->hint]) }}</span>
                                    </label>
                                    <x-input-error :messages="$errors->get('confirm')" />
                                    <button class="rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white">{{ __('students.qr.reissue') }}</button>
                                </form>
                            </details>
                            <details class="rounded-md border p-3">
                                <summary class="cursor-pointer text-sm text-gray-700">{{ __('students.qr.revoke') }}</summary>
                                <form method="POST" action="{{ route('students.qr.revoke', $student) }}" class="mt-3 flex gap-2">
                                    @csrf @method('DELETE')
                                    <label for="reason" class="sr-only">{{ __('students.qr.reason') }}</label>
                                    <input id="reason" name="reason" required minlength="5" placeholder="{{ __('students.qr.reason') }}" class="flex-1 rounded-md border-gray-300 text-sm">
                                    <button class="rounded-md bg-red-600 px-3 py-2 text-sm text-white">{{ __('students.qr.revoke') }}</button>
                                </form>
                            </details>
                            <x-input-error :messages="$errors->get('reason')" />
                        @endif
                    @endcan
                </div>
            </section>

            @can('movements.adjust')
                <section class="bg-white rounded-lg shadow-sm p-5 print:hidden">
                    <h2 class="text-sm font-semibold uppercase text-gray-500">{{ __('adjustments.title') }}</h2>
                    <form method="POST" action="{{ route('students.adjustments.store', $student) }}" class="mt-3 space-y-3" autocomplete="off">
                        @csrf
                        <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <select name="kind" aria-label="{{ __('adjustments.kind') }}" class="w-full rounded-md border-gray-300 text-sm">
                            @foreach (['ADD', 'REMOVE', 'REFUND'] as $k)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ __('adjustments.kinds.'.$k) }}</option>@endforeach
                        </select>
                        <input name="quantity" type="number" min="1" max="1000" required value="{{ old('quantity', 1) }}" aria-label="{{ __('adjustments.quantity') }}" class="w-full rounded-md border-gray-300 text-sm">
                        <input name="reason" required minlength="5" maxlength="300" value="{{ old('reason') }}" placeholder="{{ __('adjustments.reason') }}" class="w-full rounded-md border-gray-300 text-sm">
                        <x-input-error :messages="$errors->get('reason')" />
                        <button class="w-full rounded-md bg-gray-800 px-3 py-2 text-sm text-white">{{ __('adjustments.submit') }}</button>
                        <p class="text-xs text-gray-500">{{ __('adjustments.note') }}</p>
                    </form>
                </section>
            @endcan

            <section class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="text-sm font-semibold uppercase text-gray-500">{{ __('students.guardians') }}</h2>
                <ul class="mt-2 space-y-2">
                    @forelse ($guardians as $g)
                        <li>
                            <div class="font-medium">{{ $g->full_name }} <span class="text-sm text-gray-500">· {{ __('app.relationships.'.$g->pivot->relationship) }}</span></div>
                            <div class="text-sm text-gray-500">{{ $g->email }} · {{ $g->phone }}</div>
                        </li>
                    @empty
                        <li class="text-gray-500">{{ __('students.no_guardians') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="lg:col-span-2 bg-white rounded-lg shadow-sm overflow-hidden print:hidden">
            <h2 class="px-5 pt-5 text-sm font-semibold uppercase text-gray-500">{{ __('students.movements') }}</h2>
            <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2">{{ __('students.movement.date') }}</th>
                        <th class="px-4 py-2">{{ __('students.movement.type') }}</th>
                        <th class="px-4 py-2 text-right">{{ __('students.movement.meals') }}</th>
                        <th class="px-4 py-2 text-right">{{ __('students.movement.value') }}</th>
                        <th class="px-4 py-2 text-right">{{ __('students.movement.balance') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($movements as $m)
                        <tr>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $m->displayDate() }}</td>
                            <td class="px-4 py-2">{{ __('app.movement_types.'.$m->movement_type) }}
                                @if ($m->reason)<div class="text-xs text-gray-500">{{ $m->reason }}</div>@endif</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $m->quantity_units < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $m->quantity_units > 0 ? '+' : '' }}{{ $m->quantity_units }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ \App\Support\Money::format(abs((int) $m->total_amount_minor), $m->currency_code) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums font-medium">{{ $m->balance_after_units }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">{{ __('students.no_movements') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $movements->links() }}</div>
        </section>
    </div>
</x-app-layout>
