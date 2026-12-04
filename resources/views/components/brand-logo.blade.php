{{-- The school logo when it has one, otherwise the platform logo. --}}
@props(['branding'])
@if ($branding->logoUrl())
    <img src="{{ $branding->logoUrl() }}" alt="{{ $branding->shortName ?? $branding->name }}" {{ $attributes->merge(['class' => 'object-contain']) }}>
@else
    <x-application-logo {{ $attributes }} />
@endif
