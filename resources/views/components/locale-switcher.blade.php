<form method="POST" action="{{ route('locale') }}" class="inline-flex items-center" x-data>
    @csrf
    <label for="locale-switcher" class="sr-only">{{ __('nav.language') }}</label>
    <select id="locale-switcher" name="locale" @change="$el.form.submit()"
            class="rounded-md border-gray-300 py-1 pl-2 pr-7 text-sm focus:border-emerald-500 focus:ring-emerald-500">
        @foreach (config('app.supported_locales') as $code)
            <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ __('nav.locales.'.$code) }}</option>
        @endforeach
    </select>
</form>
