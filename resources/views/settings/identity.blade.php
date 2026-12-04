<x-app-layout :title="__('nav.settings')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.settings') }}</h1></x-slot>
    @include('settings.tabs')
    <form method="POST" action="{{ route('settings.identity.update') }}" enctype="multipart/form-data" class="max-w-3xl space-y-6"
          x-data="{ primary: @js(old('brand_primary_color', $school->brand_primary_color ?? \App\Support\Branding::DEFAULT_PRIMARY)),
                    accent: @js(old('brand_accent_color', $school->brand_accent_color ?? \App\Support\Branding::DEFAULT_ACCENT)),
                    logoPreview: null }">
        @csrf @method('PUT')

        {{-- Identity --}}
        <section class="bg-white rounded-lg shadow-sm p-6 space-y-4">
            <h2 class="font-semibold text-gray-900">{{ __('settings.identity.identity_title') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-input-label for="name" :value="__('settings.identity.fields.name')" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full" maxlength="200" required :value="old('name', $school->name)" />
                    <x-input-error :messages="$errors->get('name')" />
                </div>
                <div>
                    <x-input-label for="short_name" :value="__('settings.identity.fields.short_name')" />
                    <x-text-input id="short_name" name="short_name" class="mt-1 block w-full" maxlength="40" :value="old('short_name', $school->short_name)" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('settings.identity.short_name_help') }}</p>
                    <x-input-error :messages="$errors->get('short_name')" />
                </div>
                <div>
                    <x-input-label for="motto" :value="__('settings.identity.fields.motto')" />
                    <x-text-input id="motto" name="motto" class="mt-1 block w-full" maxlength="150" :value="old('motto', $school->motto)" />
                    <x-input-error :messages="$errors->get('motto')" />
                </div>
            </div>

            <div class="flex flex-wrap items-start gap-6">
                <div class="flex h-28 w-48 items-center justify-center rounded-lg border border-dashed border-gray-300 bg-gray-50 p-2">
                    <template x-if="logoPreview"><img :src="logoPreview" alt="" class="max-h-24 max-w-full object-contain"></template>
                    <template x-if="!logoPreview">
                        @if ($branding->logoUrl())
                            <img src="{{ $branding->logoUrl() }}" alt="{{ __('settings.identity.fields.logo') }}" class="max-h-24 max-w-full object-contain">
                        @else
                            <span class="text-xs text-gray-400">{{ __('settings.identity.no_logo') }}</span>
                        @endif
                    </template>
                </div>
                <div class="flex-1 min-w-[14rem] space-y-2">
                    <x-input-label for="logo" :value="__('settings.identity.fields.logo')" />
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm"
                           @change="logoPreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                    <p class="text-xs text-gray-500">{{ __('settings.identity.logo_help') }}</p>
                    <x-input-error :messages="$errors->get('logo')" />
                    @if ($school->logo_path)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1" class="rounded border-gray-300"> {{ __('settings.identity.remove_logo') }}</label>
                    @endif
                </div>
            </div>
        </section>

        {{-- Colors and font --}}
        <section class="bg-white rounded-lg shadow-sm p-6 space-y-4">
            <h2 class="font-semibold text-gray-900">{{ __('settings.identity.colors_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('settings.identity.colors_help') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['brand_primary_color' => 'primary', 'brand_accent_color' => 'accent'] as $field => $model)
                    <div>
                        <x-input-label :for="$field" :value="__('settings.identity.fields.'.$field)" />
                        <div class="mt-1 flex items-center gap-2">
                            <input type="color" x-model="{{ $model }}" aria-label="{{ __('settings.identity.fields.'.$field) }}" class="h-10 w-14 cursor-pointer rounded border border-gray-300">
                            <input id="{{ $field }}" name="{{ $field }}" x-model="{{ $model }}" maxlength="7" pattern="#[0-9a-fA-F]{6}" class="w-32 rounded-md border-gray-300 font-mono text-sm">
                        </div>
                        <x-input-error :messages="$errors->get($field)" />
                    </div>
                @endforeach
            </div>
            <div class="rounded-lg border p-4" :style="`border-top: 6px solid ${accent}`">
                <p class="text-xs uppercase text-gray-500">{{ __('settings.identity.preview') }}</p>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <span class="rounded-md px-4 py-2 text-sm font-semibold text-white" :style="`background:${primary}`">{{ __('settings.identity.preview_button') }}</span>
                    <span class="rounded-full px-3 py-1 text-sm font-semibold" :style="`background:${accent}`">{{ __('settings.identity.preview_accent') }}</span>
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ __('settings.identity.preview_note') }}</p>
            </div>
            <div>
                <x-input-label for="brand_font" :value="__('settings.identity.fields.brand_font')" />
                <select id="brand_font" name="brand_font" class="mt-1 rounded-md border-gray-300 text-sm">
                    @foreach ($fonts as $f)
                        <option value="{{ $f }}" @selected(old('brand_font', $school->brand_font) === $f)>{{ __('settings.identity.fonts.'.$f) }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        {{-- QR stickers --}}
        <section class="bg-white rounded-lg shadow-sm p-6 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('settings.identity.sticker_title') }}</h2>
            @foreach ($stickerModes as $mode)
                <label class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                    <input type="radio" name="sticker_logo" value="{{ $mode }}" @checked(old('sticker_logo', $school->sticker_logo) === $mode) class="mt-1 text-brand-600">
                    <span><span class="font-medium">{{ __('settings.identity.sticker_modes.'.$mode) }}</span>
                        <span class="block text-sm text-gray-600">{{ __('settings.identity.sticker_help.'.$mode) }}</span></span>
                </label>
            @endforeach
            <x-input-error :messages="$errors->get('sticker_logo')" />
        </section>

        {{-- Contact and messages --}}
        <section class="bg-white rounded-lg shadow-sm p-6 space-y-4">
            <h2 class="font-semibold text-gray-900">{{ __('settings.identity.contact_title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('settings.identity.contact_help') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['contact_phone' => ['tel', 40], 'contact_email' => ['email', 190], 'contact_address' => ['text', 200], 'website_url' => ['url', 200]] as $field => [$type, $max])
                    <div>
                        <x-input-label :for="$field" :value="__('settings.identity.fields.'.$field)" />
                        <x-text-input :id="$field" :name="$field" :type="$type" :maxlength="$max" class="mt-1 block w-full" :value="old($field, $school->$field)" />
                        <x-input-error :messages="$errors->get($field)" />
                    </div>
                @endforeach
            </div>
            @foreach (['portal_welcome' => 500, 'login_message' => 300] as $field => $max)
                <div>
                    <x-input-label :for="$field" :value="__('settings.identity.fields.'.$field)" />
                    <textarea id="{{ $field }}" name="{{ $field }}" rows="3" maxlength="{{ $max }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm">{{ old($field, $school->$field) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">{{ __('settings.identity.help.'.$field) }}</p>
                    <x-input-error :messages="$errors->get($field)" />
                </div>
            @endforeach
        </section>

        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </form>
</x-app-layout>
