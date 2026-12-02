<x-app-layout :title="__('import.title')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('import.title') }}</h1></x-slot>

    <form method="POST" action="{{ route('students.import.preview') }}" enctype="multipart/form-data" class="max-w-2xl bg-white rounded-lg shadow-sm p-6 space-y-3">
        @csrf
        <p class="text-gray-700">{{ __('import.intro') }}</p>
        <p class="text-sm text-gray-500">{{ __('import.columns_hint') }}</p>
        <input type="file" name="file" accept=".csv,.txt,.xlsx,.xls" required class="block w-full text-sm" aria-label="{{ __('import.file') }}">
        <x-input-error :messages="$errors->get('file')" />
        <x-primary-button>{{ __('import.preview') }}</x-primary-button>
    </form>

    @if ($rows !== null)
        <div class="mt-6 bg-white rounded-lg shadow-sm overflow-x-auto">
            <div class="p-4 flex flex-wrap items-center justify-between gap-3">
                <p class="{{ $errors_count ? 'text-red-700' : 'text-emerald-800' }} font-medium">
                    {{ trans_choice('import.summary', count($rows), ['count' => count($rows)]) }} · {{ trans_choice('import.errors', $errors_count, ['count' => $errors_count]) }}
                    @if ($truncated)· {{ __('import.truncated') }}@endif
                </p>
                @if ($errors_count === 0 && count($rows) > 0)
                    <form method="POST" action="{{ route('students.import.store') }}">@csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-primary-button>{{ trans_choice('import.confirm', count($rows), ['count' => count($rows)]) }}</x-primary-button>
                    </form>
                @endif
            </div>
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr>
                    <th class="px-3 py-2">{{ __('import.line') }}</th>
                    @foreach (['code', 'first_names', 'last_names', 'grade'] as $c)<th class="px-3 py-2">{{ __('import.columns.'.$c) }}</th>@endforeach
                    <th class="px-3 py-2">{{ __('import.result') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $r)
                        <tr class="{{ $r['errors'] ? 'bg-red-50' : '' }}">
                            <td class="px-3 py-1.5">{{ $r['line'] }}</td><td class="px-3 py-1.5 font-mono">{{ $r['code'] }}</td>
                            <td class="px-3 py-1.5">{{ $r['first_names'] }}</td><td class="px-3 py-1.5">{{ $r['last_names'] }}</td><td class="px-3 py-1.5">{{ $r['grade'] }}</td>
                            <td class="px-3 py-1.5">@if ($r['errors'])<span class="text-red-700">{{ implode(' ', $r['errors']) }}</span>@else{{ __('import.actions.'.$r['action']) }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
