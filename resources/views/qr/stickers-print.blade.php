@php($school = app(\App\Support\CurrentSchool::class)->get())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('nav.stickers') }} · {{ $school?->name }}</title>
    <style>
        @page { size: letter; margin: 1cm !important; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; margin: 0; color: #111827; }
        .toolbar { padding: 12px; background: #ecfdf5; border-bottom: 1px solid #a7f3d0; font-size: 14px; }
        .toolbar button { font-size: 14px; padding: 6px 14px; background: #047857; color: #fff; border: 0; border-radius: 6px; cursor: pointer; }
        .sheet { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.25cm; padding: 0.2cm; }
        .sticker { border: 1px dashed #9ca3af; border-radius: 8px; padding: 0.2cm; display: flex; align-items: center; gap: 0.25cm;
                   height: 3.1cm; break-inside: avoid; page-break-inside: avoid; }
        .sticker svg { width: 2.6cm; height: 2.6cm; flex: none; }
        .name { font-weight: bold; font-size: 11pt; line-height: 1.15; }
        .meta { font-size: 9pt; color: #374151; margin-top: 3px; }
        .school { font-size: 7.5pt; color: #6b7280; margin-top: 4px; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        {{ trans_choice('qr.stickers.printed', count($stickers), ['count' => count($stickers)]) }}
        <button type="button" onclick="window.print()">{{ __('qr.stickers.print') }}</button>
    </div>
    <div class="sheet">
        @foreach ($stickers as $s)
            <div class="sticker">
                {!! $s['svg'] !!}
                <div>
                    <div class="name">{{ $s['student']->full_name }}</div>
                    <div class="meta">{{ __('students.fields.grade') }} {{ $s['student']->grade_name }} · {{ $s['student']->student_code }}</div>
                    <div class="school">{{ $school?->name }} · {{ __('app.name') }}</div>
                </div>
            </div>
        @endforeach
    </div>
</body>
</html>
