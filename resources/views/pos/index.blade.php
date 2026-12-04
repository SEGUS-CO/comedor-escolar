@php($school = app(\App\Support\CurrentSchool::class)->get())
@php($branding = \App\Support\Branding::forSchool($school))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('nav.pos') }} · {{ $branding->shortName ?? __('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.partials.brand-head')
</head>
<body class="font-sans bg-gray-900 text-white antialiased">
@include('layouts.partials.demo-banner')
<div x-data="posScreen(@js([
        'csrf' => csrf_token(),
        'servedToday' => $servedToday,
        'urls' => ['scan' => route('pos.scan'), 'search' => route('pos.search'), 'stats' => route('pos.stats'), 'reverse' => route('pos.reverse')],
        'i18n' => __('pos.js'),
     ]))" class="min-h-screen flex flex-col">

    {{-- Top bar --}}
    <header class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-brand-900 border-t-4 border-accent-base">
        <div class="flex items-center gap-3">
            <a href="{{ route('home') }}" title="{{ __('pos.exit') }}" class="rounded-lg bg-white p-1"><x-brand-logo :branding="$branding" class="h-10 w-auto max-w-[6rem]" /></a>
            <div>
                <div class="font-semibold">{{ __('nav.pos') }}</div>
                <div class="text-sm text-gray-400">{{ $school?->name }} · {{ auth()->user()->name }}</div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <div class="rounded-xl bg-gray-700 px-4 py-2 text-center">
                <div class="text-xs uppercase tracking-wide text-gray-300">{{ __('pos.served_today') }}</div>
                <div class="text-3xl font-bold tabular-nums" x-text="servedToday" data-testid="served-today">{{ $servedToday }}</div>
            </div>
            <button type="button" @click.stop="openCamera()" class="rounded-xl bg-accent-600 hover:bg-accent-700 ring-1 ring-white/20 px-4 py-3 font-semibold">{{ __('pos.camera') }}</button>
            <button type="button" @click.stop="searchOpen = true; $nextTick(() => $refs.search.focus())" class="rounded-xl bg-gray-700 hover:bg-gray-600 px-4 py-3 font-semibold">{{ __('pos.search') }}</button>
            @if ($canReverse)
                <button type="button" @click.stop="reverseOpen = true; $nextTick(() => $refs.reason.focus())" :disabled="!lastMovement"
                        class="rounded-xl bg-gray-700 hover:bg-gray-600 px-4 py-3 font-semibold disabled:opacity-40">{{ __('pos.reverse_last') }}</button>
            @endif
            <a href="{{ route('home') }}" class="rounded-xl bg-gray-700 hover:bg-gray-600 px-4 py-3">{{ __('pos.exit') }}</a>
        </div>
    </header>

    <main class="flex-1 grid lg:grid-cols-3 gap-4 p-4">
        <section class="lg:col-span-2 flex flex-col gap-4">
            {{-- Scanner input: a USB QR reader types the token and presses Enter --}}
            <form @submit.prevent="scan()" class="flex gap-2">
                <label for="scan" class="sr-only">{{ __('pos.scan_label') }}</label>
                <input id="scan" x-ref="scan" x-model="code" autocomplete="off" autocapitalize="off" spellcheck="false"
                       @blur="setTimeout(() => focus(), 300)" @if (! $canRegister) disabled @endif
                       placeholder="{{ __('pos.scan_placeholder') }}"
                       class="flex-1 rounded-2xl border-0 bg-white text-gray-900 text-2xl px-5 py-4 focus:ring-4 focus:ring-brand-400">
                <button type="submit" class="rounded-2xl bg-accent-600 hover:bg-accent-700 px-6 text-xl font-semibold">{{ __('pos.register') }}</button>
            </form>

            {{-- Result --}}
            <div class="flex-1 rounded-3xl flex flex-col items-center justify-center text-center p-8 transition-colors min-h-[22rem]"
                 :class="colorClass" aria-live="assertive" data-testid="pos-result">
                <template x-if="busy">
                    <div class="text-3xl font-semibold" x-text="retrying ? t.retrying : t.working"></div>
                </template>
                <template x-if="!busy && !result">
                    <div>
                        <div class="text-4xl font-bold">{{ __('pos.ready_title') }}</div>
                        <div class="mt-3 text-xl text-gray-300">{{ __('pos.ready_message') }}</div>
                    </div>
                </template>
                <template x-if="!busy && result">
                    <div>
                        <div class="text-5xl sm:text-6xl font-extrabold" x-text="result.title"></div>
                        <template x-if="result.student">
                            <div class="mt-6">
                                <div class="text-4xl font-bold" x-text="result.student.name"></div>
                                <div class="mt-2 text-2xl opacity-90">
                                    <span x-text="t.grade + ' ' + result.student.grade"></span> · <span x-text="result.student.code"></span>
                                </div>
                            </div>
                        </template>
                        <div class="mt-6 text-3xl font-semibold" x-text="result.message"></div>
                        <template x-if="result.was_duplicate">
                            <div class="mt-4 text-lg opacity-90" x-text="t.duplicate"></div>
                        </template>
                    </div>
                </template>
            </div>
        </section>

        {{-- Recent --}}
        <aside class="rounded-3xl bg-gray-800 p-4">
            <h2 class="text-lg font-semibold mb-3">{{ __('pos.recent') }}</h2>
            <ul class="space-y-2">
                <template x-for="item in history" :key="item.at + item.title">
                    <li class="rounded-xl bg-gray-700 px-3 py-2 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-medium" x-text="item.student?.name"></div>
                            <div class="text-sm text-gray-300" x-text="item.title"></div>
                        </div>
                        <div class="text-right">
                            <div class="text-sm tabular-nums" x-text="item.at"></div>
                            <div class="text-xs text-gray-300" x-show="item.balance !== null" x-text="t.balance + ': ' + item.balance"></div>
                        </div>
                    </li>
                </template>
                <li x-show="history.length === 0" class="text-gray-400">{{ __('pos.no_recent') }}</li>
            </ul>
        </aside>
    </main>

    {{-- Manual search --}}
    <div x-show="searchOpen" x-cloak class="fixed inset-0 bg-black/70 flex items-start justify-center p-4 pt-20" @click.self="searchOpen = false; focus()" @keydown.escape.window="searchOpen = false; focus()">
        <div class="w-full max-w-xl rounded-2xl bg-white text-gray-900 p-4" @click.stop>
            <label for="pos-search" class="font-semibold">{{ __('pos.search_label') }}</label>
            <input id="pos-search" x-ref="search" x-model="searchTerm" @input.debounce.250ms="search()" autocomplete="off"
                   class="mt-2 w-full rounded-xl border-gray-300 text-xl" placeholder="{{ __('pos.search_placeholder') }}">
            <ul class="mt-3 divide-y max-h-96 overflow-y-auto">
                <template x-for="s in searchResults" :key="s.id">
                    <li><button type="button" @click="chooseStudent(s)" class="w-full text-left py-3 px-2 hover:bg-brand-50 flex justify-between">
                        <span><span class="font-semibold" x-text="s.name"></span> <span class="text-gray-500" x-text="'· ' + s.grade + ' · ' + s.code"></span></span>
                        <span class="tabular-nums" x-text="s.balance"></span>
                    </button></li>
                </template>
            </ul>
            <button type="button" @click="searchOpen = false; focus()" class="mt-3 text-gray-600 underline">{{ __('pos.close') }}</button>
        </div>
    </div>

    {{-- Camera --}}
    <div x-show="cameraOpen" x-cloak class="fixed inset-0 bg-black/80 flex flex-col items-center justify-center p-4 gap-4">
        <div id="pos-camera" class="w-full max-w-md bg-black rounded-2xl overflow-hidden"></div>
        <button type="button" @click="closeCamera()" class="rounded-xl bg-white text-gray-900 px-6 py-3 font-semibold">{{ __('pos.close') }}</button>
    </div>

    {{-- Reverse last meal --}}
    @if ($canReverse)
        <div x-show="reverseOpen" x-cloak class="fixed inset-0 bg-black/70 flex items-center justify-center p-4" @keydown.escape.window="reverseOpen = false; focus()">
            <form @submit.prevent="reverse()" class="w-full max-w-lg rounded-2xl bg-white text-gray-900 p-5 space-y-3" @click.stop>
                <h2 class="text-xl font-semibold">{{ __('pos.reverse_title') }}</h2>
                <p x-show="lastMovement" class="text-gray-700"><span x-text="lastMovement?.student?.name"></span></p>
                <label for="reason" class="block font-medium">{{ __('pos.reverse_reason') }}</label>
                <input id="reason" x-ref="reason" x-model="reverseReason" minlength="5" required class="w-full rounded-xl border-gray-300" autocomplete="off">
                <div class="flex gap-2 justify-end">
                    <button type="button" @click="reverseOpen = false; focus()" class="rounded-xl px-4 py-2 bg-gray-200">{{ __('pos.close') }}</button>
                    <button type="submit" class="rounded-xl px-4 py-2 bg-red-600 text-white font-semibold">{{ __('pos.reverse_confirm') }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
</body>
</html>
