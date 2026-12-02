<x-app-layout :title="$student->exists ? __('students.edit') : __('students.new')">
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ $student->exists ? __('students.edit') : __('students.new') }}</h1>
    </x-slot>

    <form method="POST" action="{{ $student->exists ? route('students.update', $student) : route('students.store') }}" class="max-w-2xl bg-white p-6 rounded-lg shadow-sm space-y-4" autocomplete="off">
        @csrf
        @if ($student->exists) @method('PUT') @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="student_code" :value="__('students.fields.code')" />
                <x-text-input id="student_code" name="student_code" class="mt-1 w-full" :value="old('student_code', $student->student_code)" required />
                <x-input-error :messages="$errors->get('student_code')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="grade_name" :value="__('students.fields.grade')" />
                <x-text-input id="grade_name" name="grade_name" list="grades" class="mt-1 w-full" :value="old('grade_name', $student->grade_name)" required />
                <datalist id="grades">@foreach ($grades as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
                <x-input-error :messages="$errors->get('grade_name')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="first_names" :value="__('students.fields.first_names')" />
                <x-text-input id="first_names" name="first_names" class="mt-1 w-full" :value="old('first_names', $student->first_names)" required />
                <x-input-error :messages="$errors->get('first_names')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="last_names" :value="__('students.fields.last_names')" />
                <x-text-input id="last_names" name="last_names" class="mt-1 w-full" :value="old('last_names', $student->last_names)" required />
                <x-input-error :messages="$errors->get('last_names')" class="mt-1" />
            </div>
        </div>
        <label class="inline-flex items-center gap-2">
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" class="rounded border-gray-300 text-emerald-600" @checked(old('active', $student->active ?? true))>
            <span>{{ __('students.fields.active') }}</span>
        </label>
        <div class="flex gap-3">
            <x-primary-button>{{ __('students.save') }}</x-primary-button>
            <a href="{{ $student->exists ? route('students.show', $student) : route('students.index') }}" class="px-4 py-2 text-sm text-gray-600">{{ __('students.cancel') }}</a>
        </div>
    </form>
</x-app-layout>
