{{-- Fictitious data: says so on every page, so nobody takes the demo for the real thing. Expects $branding. --}}
@if ($branding->isDemo)
    <div class="bg-amber-100 border-b border-amber-300 px-4 py-1.5 text-center text-xs font-medium text-amber-900 print:hidden" role="note">
        {{ __('app.demo_banner') }}
    </div>
@endif
