<x-app-layout :title="__('nav.settings')">
    <x-slot name="header"><h1 class="font-semibold text-xl text-gray-800">{{ __('nav.settings') }}</h1></x-slot>
    @include('settings.tabs')
    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('settings.users.store') }}" class="bg-white rounded-lg shadow-sm p-6 space-y-4 h-fit" autocomplete="off">
            @csrf
            <h2 class="font-semibold">{{ __('settings.new_user') }}</h2>
            <div><x-input-label for="name" :value="__('settings.user_fields.name')" /><x-text-input id="name" name="name" class="mt-1 w-full" :value="old('name')" required /></div>
            <div><x-input-label for="email" :value="__('settings.user_fields.email')" /><x-text-input id="email" name="email" type="email" class="mt-1 w-full" :value="old('email')" required />
                <x-input-error :messages="$errors->get('email')" class="mt-1" /></div>
            <div><x-input-label for="role" :value="__('settings.user_fields.role')" />
                <select id="role" name="role" class="mt-1 w-full rounded-md border-gray-300">
                    @foreach ($roles as $r)<option value="{{ $r }}" @selected(old('role') === $r)>{{ __('settings.roles.'.$r) }}</option>@endforeach
                </select></div>
            <p class="text-xs text-gray-500">{{ __('settings.user_note') }}</p>
            <x-primary-button>{{ __('settings.create_user') }}</x-primary-button>
        </form>
        <div class="lg:col-span-2 bg-white rounded-lg shadow-sm overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr>
                    <th class="px-4 py-2">{{ __('settings.user_fields.name') }}</th><th class="px-4 py-2">{{ __('settings.user_fields.role') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($users as $rows)
                        <tr>
                            <td class="px-4 py-2"><div class="font-medium">{{ $rows->first()->name }}</div><div class="text-gray-500">{{ $rows->first()->email }}</div></td>
                            <td class="px-4 py-2 space-y-1">
                                @foreach ($rows as $row)
                                    <form method="POST" action="{{ route('settings.users.revoke', $row->user_role_id) }}" class="flex items-center gap-2">
                                        @csrf @method('DELETE')
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5">{{ __('settings.roles.'.$row->role) }}</span>
                                        @if ((int) $row->id !== (int) auth()->id())<button class="text-xs text-red-700 hover:underline">{{ __('settings.revoke') }}</button>@endif
                                    </form>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
