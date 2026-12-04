@props(['active', 'icon' => null])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-sm font-semibold text-brand-800 bg-brand-50 ring-1 ring-brand-200 focus:outline-none focus:ring-2 focus:ring-brand-400 transition duration-150 ease-in-out'
            : 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-sm font-medium text-gray-600 hover:text-brand-800 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-300 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes, 'title' => trim(strip_tags($slot))]) }} @if ($active ?? false) aria-current="page" @endif>
    @if ($icon)<x-nav-icon :name="$icon" @class(['text-brand-600' => $active ?? false, 'text-gray-400' => ! ($active ?? false)]) />@endif
    {{-- On medium screens only the icon fits (the label is the tooltip); from xl on, icon and label. --}}
    <span @class(['whitespace-nowrap', 'sr-only xl:not-sr-only' => $icon])>{{ $slot }}</span>
</a>
