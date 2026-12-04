@props(['label', 'value', 'hint' => null, 'tone' => 'brand'])
<div {{ $attributes->class(['bg-white rounded-lg shadow-sm p-5 border-l-4', 'border-brand-500' => $tone === 'brand', 'border-emerald-500' => $tone === 'emerald', 'border-amber-500' => $tone === 'amber']) }}>
    <div class="text-sm text-gray-500">{{ $label }}</div>
    <div class="mt-1 text-3xl font-bold tabular-nums text-gray-900">{{ $value }}</div>
    @if ($hint)<div class="mt-1 text-xs text-gray-500">{{ $hint }}</div>@endif
</div>
