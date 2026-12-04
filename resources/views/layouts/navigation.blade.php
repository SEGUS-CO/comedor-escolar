@php
    $items = [
        ['dashboard', 'dashboard', 'reports.view'],
        ['pos.index', 'pos', 'pos.access'],
        ['students.index', 'students', 'students.view'],
        ['top-ups.index', 'top_ups', 'top_ups.view'],
        ['qr.stickers', 'stickers', 'qr_tokens.print'],
        ['reports.index', 'reports', 'reports.view'],
        ['settings.index', 'settings', 'schools.manage'],
        ['portal.index', 'portal', 'guardian_portal.access'],
    ];
    $visible = array_filter($items, fn ($i) => Route::has($i[0]) && ($i[0] === 'settings.index'
        ? Gate::any(['settings.regional', 'prices.manage', 'schools.manage', 'users.manage']) : Gate::allows($i[2])));
    $school = app(\App\Support\CurrentSchool::class)->get();
@endphp
<nav x-data="{ open: false }" class="bg-white border-t-4 border-t-accent-base border-b border-gray-200 print:hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex items-center gap-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2 shrink-0">
                    <x-brand-logo :branding="$branding" class="h-10 w-auto max-w-[8rem]" />
                    <span class="hidden sm:block font-semibold text-brand-800">{{ $branding->shortName ?? __('app.name') }}</span>
                </a>
                <div class="hidden lg:flex lg:items-center lg:gap-1">
                    @foreach ($visible as [$route, $label])
                        <x-nav-link :href="route($route)" :icon="$label" :active="request()->routeIs(explode('.', $route)[0].'.*') || request()->routeIs($route)">
                            {{ __('nav.'.$label) }}
                        </x-nav-link>
                    @endforeach
                </div>
            </div>

            <div class="hidden lg:flex lg:items-center lg:gap-4">
                @if ($school)
                    <span class="hidden 2xl:inline text-sm text-gray-500" title="{{ __('nav.school') }}">{{ $school->name }}</span>
                @endif
                <x-locale-switcher />
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium rounded-md text-gray-600 hover:text-gray-900 focus:outline-none" title="{{ Auth::user()->name }}">
                            <x-nav-icon name="profile" class="h-6 w-6 text-brand-600" />
                            <span class="hidden 2xl:inline whitespace-nowrap">{{ Auth::user()->name }}</span>
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">{{ __('nav.profile') }}</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('nav.logout') }}</x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <div class="-me-2 flex items-center lg:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-500 hover:bg-gray-100" aria-label="{{ __('nav.menu') }}">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div :class="{'block': open, 'hidden': ! open}" class="hidden lg:hidden border-t border-gray-200">
        <div class="pt-2 pb-3 space-y-1">
            @foreach ($visible as [$route, $label])
                <x-responsive-nav-link :href="route($route)" :icon="$label" :active="request()->routeIs(explode('.', $route)[0].'.*') || request()->routeIs($route)">{{ __('nav.'.$label) }}</x-responsive-nav-link>
            @endforeach
        </div>
        <div class="pt-4 pb-3 border-t border-gray-200 px-4 space-y-3">
            <div>
                <div class="font-medium text-gray-800">{{ Auth::user()->name }}</div>
                <div class="text-sm text-gray-500">{{ Auth::user()->email }}</div>
                @if ($school)<div class="text-sm text-gray-500">{{ $school->name }}</div>@endif
            </div>
            <x-locale-switcher />
            <x-responsive-nav-link :href="route('profile.edit')" icon="profile">{{ __('nav.profile') }}</x-responsive-nav-link>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-responsive-nav-link :href="route('logout')" icon="logout" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('nav.logout') }}</x-responsive-nav-link>
            </form>
        </div>
    </div>
</nav>
