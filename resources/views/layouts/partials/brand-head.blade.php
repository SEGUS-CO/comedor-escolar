{{-- School look: colors, font and favicon (App\Support\Branding). Expects $branding. --}}
<style>{!! $branding->cssVariables() !!}</style>
@if ($branding->logoUrl())
    <link rel="icon" href="{{ $branding->logoUrl() }}" type="image/png">
@else
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
@endif
<meta name="theme-color" content="{{ $branding->primary ?? \App\Support\Branding::DEFAULT_PRIMARY }}">
