<x-app-layout :title="__('nav.profile')">
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('nav.profile') }}</h2>
    </x-slot>

    <div class="space-y-6">
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">@include('profile.partials.update-profile-information-form')</div>
        </div>
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">@include('profile.partials.update-password-form')</div>
        </div>
    </div>
</x-app-layout>
