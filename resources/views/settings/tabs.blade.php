<nav class="mb-6 flex flex-wrap gap-2 border-b border-gray-200" aria-label="{{ __('nav.settings') }}">
    @foreach ([['settings.identity', 'schools.manage', 'identity'], ['settings.regional', 'settings.regional', 'regional'], ['settings.prices', 'prices.manage', 'prices'], ['settings.payments', 'schools.manage', 'payments'], ['settings.users', 'users.manage', 'users']] as [$route, $perm, $label])
        @can($perm)
            <a href="{{ route($route) }}" class="-mb-px border-b-2 px-4 py-2 text-sm font-medium {{ request()->routeIs($route) ? 'border-brand-600 text-brand-800' : 'border-transparent text-gray-600 hover:text-gray-900' }}">{{ __('settings.tabs.'.$label) }}</a>
        @endcan
    @endforeach
</nav>
