<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 1.5cm !important; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #111827; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 6px 0; vertical-align: top; }
        .muted { color: #6b7280; }
        .total { background: #f3f4f6; padding: 12px; font-size: 16pt; font-weight: bold; }
        .head td { border-bottom: 1px solid #d1d5db; padding-bottom: 12px; }
        .sign td { padding-top: 60px; }
        .line { border-top: 1px solid #9ca3af; padding-top: 6px; width: 45%; }
    </style>
</head>
<body>
    <table class="head"><tr>
        <td><strong style="font-size:15pt">{{ $school->name }}</strong>@if ($school->tax_id)<br><span class="muted">{{ __('top_ups.tax_id') }} {{ $school->tax_id }}</span>@endif</td>
        <td style="text-align:right"><span class="muted">{{ __('top_ups.receipt') }}</span><br><strong style="font-size:15pt">#{{ $number }}</strong><br><span class="muted">{{ $date }}</span></td>
    </tr></table>
    <table style="margin-top:16px">
        <tr><td class="muted">{{ __('top_ups.fields.student') }}</td><td>{{ $student->full_name }}</td></tr>
        <tr><td class="muted">{{ __('students.fields.grade') }}</td><td>{{ $student->grade_name }} · {{ $student->student_code }}</td></tr>
        <tr><td class="muted">{{ __('top_ups.fields.channel') }}</td><td>{{ __('app.top_up_channels.'.$topUp->channel) }}</td></tr>
        <tr><td class="muted">{{ __('top_ups.fields.quantity') }}</td><td>{{ trans_choice('students.meals', (int) $topUp->quantity_units, ['count' => (int) $topUp->quantity_units]) }}</td></tr>
        <tr><td class="muted">{{ __('top_ups.unit_price') }}</td><td>{{ $unit }}</td></tr>
        <tr><td class="muted">{{ __('top_ups.fields.status') }}</td><td>{{ __('app.statuses.'.$topUp->status) }}</td></tr>
    </table>
    <table style="margin-top:16px"><tr><td class="total">{{ __('top_ups.total') }}</td><td class="total" style="text-align:right">{{ $total }}</td></tr></table>
    <table class="sign"><tr>
        <td class="line">{{ __('top_ups.received_by') }}: {{ $topUp->createdBy?->name }}</td><td style="width:10%"></td>
        <td class="line">{{ __('top_ups.signature') }}</td>
    </tr></table>
    <p class="muted" style="margin-top:24px; font-size:8pt">{{ __('app.name') }} · {{ __('top_ups.receipt_footer') }}</p>
</body>
</html>
