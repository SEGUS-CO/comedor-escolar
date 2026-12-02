<x-app-layout :title="__('top_ups.receipt')">
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800">{{ __('top_ups.receipt') }} #{{ $number }}</h1>
        <div class="flex gap-2 print:hidden">
            @if ($topUp->status === 'PENDING' && $topUp->channel === 'TRANSFER')
                @can('top_ups.verify_transfers')
                    <a href="{{ route('top-ups.transfers') }}" class="rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white">{{ __('top_ups.transfer.title') }}</a>
                @endcan
            @elseif ($topUp->status === 'PENDING')
                @can('top_ups.approve')
                    <form method="POST" action="{{ route('top-ups.approve', $topUp) }}">@csrf
                        <button class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">{{ __('top_ups.approve') }}</button></form>
                @endcan
            @endif
            <button type="button" onclick="window.print()" class="rounded-md bg-gray-800 px-4 py-2 text-sm text-white">{{ __('top_ups.print') }}</button>
            <a href="{{ route('top-ups.receipt.pdf', $topUp) }}" class="rounded-md bg-white border px-4 py-2 text-sm">{{ __('top_ups.pdf') }}</a>
            @can('top_ups.cash')<a href="{{ route('top-ups.create') }}" class="rounded-md bg-white border px-4 py-2 text-sm">{{ __('top_ups.new') }}</a>@endcan
        </div>
    </x-slot>
    <style>@page { size: letter; margin: 1.5cm !important; }</style>
    <div class="max-w-2xl mx-auto bg-white rounded-lg shadow-sm p-8 print:shadow-none">
        @include('top-ups.partials.receipt-body')
    </div>
</x-app-layout>
