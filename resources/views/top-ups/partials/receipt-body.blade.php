<div class="flex items-start justify-between border-b pb-4">
    <div>
        <div class="text-xl font-bold">{{ $school->name }}</div>
        @if ($school->tax_id)<div class="text-sm text-gray-500">{{ __('top_ups.tax_id') }} {{ $school->tax_id }}</div>@endif
    </div>
    <div class="text-right">
        <div class="text-sm uppercase text-gray-500">{{ __('top_ups.receipt') }}</div>
        <div class="text-2xl font-mono">#{{ $number }}</div>
        <div class="text-sm text-gray-500">{{ $date }}</div>
    </div>
</div>
<dl class="mt-6 grid grid-cols-2 gap-y-3 text-sm">
    <dt class="text-gray-500">{{ __('top_ups.fields.student') }}</dt><dd class="font-medium">{{ $student->full_name }}</dd>
    <dt class="text-gray-500">{{ __('students.fields.grade') }}</dt><dd>{{ $student->grade_name }} · {{ $student->student_code }}</dd>
    <dt class="text-gray-500">{{ __('top_ups.fields.channel') }}</dt><dd>{{ __('app.top_up_channels.'.$topUp->channel) }}</dd>
    <dt class="text-gray-500">{{ __('top_ups.fields.quantity') }}</dt><dd>{{ trans_choice('students.meals', (int) $topUp->quantity_units, ['count' => (int) $topUp->quantity_units]) }}</dd>
    <dt class="text-gray-500">{{ __('top_ups.unit_price') }}</dt><dd>{{ $unit }}</dd>
    @if ($topUp->transfer_reference)<dt class="text-gray-500">{{ __('top_ups.transfer.reference') }}</dt><dd class="font-mono">{{ $topUp->transfer_reference }}</dd>@endif
    <dt class="text-gray-500">{{ __('top_ups.fields.status') }}</dt><dd>{{ __('app.statuses.'.$topUp->status) }}</dd>
    @if ($topUp->rejection_reason)<dt class="text-gray-500">{{ __('top_ups.transfer.rejection_reason') }}</dt><dd>{{ $topUp->rejection_reason }}</dd>@endif
    @if ($topUp->purchase)<dt class="text-gray-500">{{ __('top_ups.balance_after') }}</dt><dd>{{ trans_choice('students.meals', (int) $topUp->purchase->balance_after_units, ['count' => (int) $topUp->purchase->balance_after_units]) }}</dd>@endif
    @if ($topUp->notes)<dt class="text-gray-500">{{ __('top_ups.fields.notes') }}</dt><dd>{{ $topUp->notes }}</dd>@endif
</dl>
<div class="mt-6 flex items-center justify-between rounded-lg bg-gray-50 p-4">
    <span class="font-semibold">{{ __('top_ups.total') }}</span>
    <span class="text-2xl font-bold">{{ $total }}</span>
</div>
<div class="mt-10 grid grid-cols-2 gap-8 text-sm text-gray-600">
    <div class="border-t pt-2">{{ __('top_ups.received_by') }}: {{ $topUp->createdBy?->name }}</div>
    <div class="border-t pt-2">{{ __('top_ups.signature') }}</div>
</div>
<p class="mt-6 text-xs text-gray-400">{{ __('app.name') }} · {{ __('top_ups.receipt_footer') }}</p>
