<x-app-layout :title="__('top_ups.new')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('top_ups.new') }}</h1></x-slot>

    @if (! $price)
        <div class="mb-4 rounded-md bg-red-50 border border-red-200 p-4 text-red-800">{{ __('errors.NO_ACTIVE_PRICE', ['date' => \App\Support\SchoolTime::formatDate(\App\Support\SchoolTime::today())]) }}</div>
    @endif

    <form method="POST" action="{{ route('top-ups.store') }}" autocomplete="off" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-3"
          x-data="topUpForm(@js([
              'student' => $student ? ['id' => $student->id, 'name' => $student->full_name, 'grade' => $student->grade_name, 'code' => $student->student_code, 'balance' => (int) $student->balance_units] : null,
              'quantity' => (int) old('quantity', 10),
              'channel' => old('channel', 'CASH'),
              'urls' => ['students' => route('top-ups.students'), 'quote' => route('top-ups.quote')],
          ]))">
        @csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}">
        <input type="hidden" name="student_id" :value="student?.id">

        <section class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="font-semibold text-gray-800">1. {{ __('top_ups.fields.student') }}</h2>
                <template x-if="student">
                    <div class="mt-3 flex items-center justify-between rounded-lg bg-emerald-50 border border-emerald-200 p-3">
                        <div><div class="font-semibold" x-text="student.name"></div>
                            <div class="text-sm text-gray-600"><span x-text="student.grade"></span> · <span x-text="student.code"></span> · {{ __('students.fields.balance') }}: <span x-text="student.balance"></span></div></div>
                        <button type="button" @click="student = null" class="text-sm text-emerald-800 underline">{{ __('top_ups.change') }}</button>
                    </div>
                </template>
                <div x-show="!student" class="mt-3">
                    <label for="student-search" class="sr-only">{{ __('top_ups.search_student') }}</label>
                    <input id="student-search" x-model="term" @input.debounce.250ms="search()" placeholder="{{ __('top_ups.search_student') }}" class="w-full rounded-md border-gray-300">
                    <ul class="mt-2 divide-y rounded-md border" x-show="results.length">
                        <template x-for="s in results" :key="s.id">
                            <li><button type="button" @click="student = s; results = []; term = ''" class="w-full text-left px-3 py-2 hover:bg-emerald-50">
                                <span class="font-medium" x-text="s.name"></span> <span class="text-sm text-gray-500" x-text="s.grade + ' · ' + s.code"></span></button></li>
                        </template>
                    </ul>
                </div>
                <x-input-error :messages="$errors->get('student_id')" class="mt-2" />
            </div>

            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="font-semibold text-gray-800">2. {{ __('top_ups.fields.quantity') }}</h2>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($shortcuts as $s)
                        <button type="button" @click="setQuantity({{ $s['units'] }})" :class="quantity === {{ $s['units'] }} ? 'bg-emerald-700 text-white' : 'bg-gray-100 text-gray-800'"
                                class="rounded-full px-4 py-2 text-sm font-semibold">{{ $s['label'] }}</button>
                    @endforeach
                </div>
                <label for="quantity" class="mt-4 block text-sm text-gray-700">{{ __('top_ups.custom_quantity') }}</label>
                <input id="quantity" name="quantity" type="number" min="1" max="1000" x-model.number="quantity" @input.debounce.200ms="quote()" class="mt-1 w-40 rounded-md border-gray-300 text-lg">
                <x-input-error :messages="$errors->get('quantity')" class="mt-2" />
            </div>

            <div class="bg-white rounded-lg shadow-sm p-5">
                <h2 class="font-semibold text-gray-800">3. {{ __('top_ups.fields.channel') }}</h2>
                <div class="mt-3 flex gap-3">
                    @foreach (['CASH', 'TRANSFER'] as $ch)
                        <label class="flex items-center gap-2 rounded-lg border px-4 py-3 cursor-pointer has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="channel" value="{{ $ch }}" x-model="channel" class="text-emerald-600">
                            <span>{{ __('app.top_up_channels.'.$ch) }}</span>
                        </label>
                    @endforeach
                </div>
                <div x-show="channel === 'TRANSFER'" x-cloak class="mt-4 space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm text-amber-900">{{ __('top_ups.transfer.pending_note') }}</p>
                    <div>
                        <label for="transfer_reference" class="block text-sm font-medium text-gray-700">{{ __('top_ups.transfer.reference') }}</label>
                        <input id="transfer_reference" name="transfer_reference" value="{{ old('transfer_reference') }}" maxlength="60" :required="channel === 'TRANSFER'"
                               class="mt-1 w-full rounded-md border-gray-300" placeholder="{{ __('top_ups.transfer.reference_placeholder') }}">
                        <x-input-error :messages="$errors->get('transfer_reference')" class="mt-1" />
                    </div>
                    <div>
                        <label for="receipt" class="block text-sm font-medium text-gray-700">{{ __('top_ups.transfer.receipt') }}</label>
                        <input id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="mt-1 w-full text-sm">
                        <p class="text-xs text-gray-500">{{ __('top_ups.transfer.receipt_help') }}</p>
                        <x-input-error :messages="$errors->get('receipt')" class="mt-1" />
                    </div>
                </div>
                <label for="notes" class="mt-4 block text-sm text-gray-700">{{ __('top_ups.fields.notes') }}</label>
                <input id="notes" name="notes" value="{{ old('notes') }}" maxlength="300" class="mt-1 w-full rounded-md border-gray-300" placeholder="{{ __('top_ups.notes_placeholder') }}">
            </div>
        </section>

        <aside class="bg-white rounded-lg shadow-sm p-5 h-fit lg:sticky lg:top-4">
            <h2 class="font-semibold text-gray-800">{{ __('top_ups.summary') }}</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between"><dt>{{ __('top_ups.unit_price') }}</dt><dd>{{ $price ? \App\Support\Money::format((int) $price->price_minor, $price->currency_code) : '—' }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('top_ups.fields.quantity') }}</dt><dd x-text="quantity"></dd></div>
            </dl>
            <div class="mt-4 border-t pt-4">
                <div class="text-sm text-gray-500">{{ __('top_ups.total') }}</div>
                <div class="text-3xl font-bold text-gray-900" x-text="total" data-testid="top-up-total">—</div>
            </div>
            <button type="submit" :disabled="!student || quantity < 1" class="mt-5 w-full rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-600 disabled:opacity-40">
                <span x-show="channel === 'TRANSFER'">{{ __('top_ups.transfer.register') }}</span>
                <span x-show="channel !== 'TRANSFER'">@can('top_ups.approve'){{ __('top_ups.register_and_approve') }}@else{{ __('top_ups.register') }}@endcan</span>
            </button>
            <p class="mt-2 text-xs text-gray-500">{{ __('top_ups.ledger_note') }}</p>
        </aside>
    </form>

    <script>
        window.topUpForm = function (config) {
            return {
                student: config.student, quantity: config.quantity, channel: config.channel, term: '', results: [], total: '—',
                init() { this.quote(); },
                setQuantity(q) { this.quantity = q; this.quote(); },
                async search() {
                    if (this.term.trim().length < 2) { this.results = []; return; }
                    const r = await fetch(config.urls.students + '?q=' + encodeURIComponent(this.term), { headers: { Accept: 'application/json' } });
                    this.results = r.ok ? await r.json() : [];
                },
                async quote() {
                    const r = await fetch(config.urls.quote + '?quantity=' + (this.quantity || 0), { headers: { Accept: 'application/json' } });
                    if (r.ok) this.total = (await r.json()).total ?? '—';
                },
            };
        };
    </script>
</x-app-layout>
