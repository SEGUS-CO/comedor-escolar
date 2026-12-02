@props(['units', 'low' => false])
<span {{ $attributes->class(['inline-flex items-center rounded-full px-3 py-1 text-sm font-semibold tabular-nums',
    'bg-red-100 text-red-800' => $units === 0,
    'bg-amber-100 text-amber-800' => $units > 0 && $low,
    'bg-emerald-100 text-emerald-800' => ! $low]) }}>{{ trans_choice('students.meals', $units, ['count' => $units]) }}</span>
