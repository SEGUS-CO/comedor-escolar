{{-- The school's contact details (Settings → Identity and contact). Nothing when none is set. --}}
@props(['school'])
@if ($school && ($school->contact_phone || $school->contact_email || $school->contact_address || $school->website_url))
    <div {{ $attributes->merge(['class' => 'text-sm text-gray-600']) }}>
        <div class="font-semibold text-gray-800">{{ __('portal.contact_title', ['school' => $school->short_name ?? $school->name]) }}</div>
        <ul class="mt-1 flex flex-wrap gap-x-5 gap-y-1">
            @if ($school->contact_phone)<li>📞 <a class="hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $school->contact_phone) }}">{{ $school->contact_phone }}</a></li>@endif
            @if ($school->contact_email)<li>✉️ <a class="hover:underline" href="mailto:{{ $school->contact_email }}">{{ $school->contact_email }}</a></li>@endif
            @if ($school->contact_address)<li>📍 {{ $school->contact_address }}</li>@endif
            @if ($school->website_url)<li>🌐 <a class="hover:underline" href="{{ $school->website_url }}" target="_blank" rel="noopener noreferrer">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($school->website_url, '/')) }}</a></li>@endif
        </ul>
    </div>
@endif
