{{-- The school's contact details (Settings → Identity and contact). Nothing when none is set. --}}
@props(['school'])
@if ($school && ($school->contact_phone || $school->contact_email || $school->contact_address || $school->website_url))
    <div {{ $attributes->merge(['class' => 'text-sm text-gray-600']) }}>
        <div class="font-semibold text-gray-800">{{ __('portal.contact_title', ['school' => $school->short_name ?? $school->name]) }}</div>
        <ul class="mt-1 flex flex-wrap gap-x-5 gap-y-1">
            @if ($school->contact_phone)<li class="flex items-center gap-1.5"><x-nav-icon name="phone" class="h-4 w-4 text-brand-600" /><a class="hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $school->contact_phone) }}">{{ $school->contact_phone }}</a></li>@endif
            @if ($school->contact_email)<li class="flex items-center gap-1.5"><x-nav-icon name="email" class="h-4 w-4 text-brand-600" /><a class="hover:underline" href="mailto:{{ $school->contact_email }}">{{ $school->contact_email }}</a></li>@endif
            @if ($school->contact_address)<li class="flex items-center gap-1.5"><x-nav-icon name="address" class="h-4 w-4 text-brand-600" />{{ $school->contact_address }}</li>@endif
            @if ($school->website_url)<li class="flex items-center gap-1.5"><x-nav-icon name="website" class="h-4 w-4 text-brand-600" /><a class="hover:underline" href="{{ $school->website_url }}" target="_blank" rel="noopener noreferrer">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($school->website_url, '/')) }}</a></li>@endif
        </ul>
    </div>
@endif
