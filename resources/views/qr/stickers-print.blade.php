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
        .toolbar { padding: 12px; background: #f3f4f6; border-bottom: 1px solid #d1d5db; font-size: 14px; }
        .toolbar button { font-size: 14px; padding: 6px 14px; background: {{ \App\Support\Branding::hex(\App\Support\Branding::shades($branding->primary ?? \App\Support\Branding::DEFAULT_PRIMARY)[700]) }}; color: #fff; border: 0; border-radius: 6px; cursor: pointer; }
        .warning { padding: 12px; background: #fffbeb; border-bottom: 1px solid #fcd34d; font-size: 14px; }
        .sheet { display: grid; grid-template-columns: repeat(3, 1fr); grid-auto-rows: 3.1cm; gap: 0.25cm; padding: 0.2cm; }
        .sheet + .sheet { break-before: page; page-break-before: always; }
        .sticker { border: 1px dashed #9ca3af; border-radius: 8px; padding: 0.2cm; display: flex; align-items: center; gap: 0.25cm;
                   break-inside: avoid; page-break-inside: avoid; }
        .qr { position: relative; width: 2.6cm; height: 2.6cm; flex: none; }
        .qr svg { width: 100%; height: 100%; display: block; }
        /* White box over the center (the QR is printed with High error correction): covers the modules under the logo. */
        .qr .logo { position: absolute; left: 50%; top: 50%; width: {{ round($logoRatio * 100, 1) }}%; height: {{ round($logoRatio * 100, 1) }}%;
                    transform: translate(-50%, -50%); background: #fff; border-radius: 3px; padding: 1px; display: flex; align-items: center; justify-content: center; }
        .qr .logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .corner-logo { height: 0.75cm; max-width: 2.2cm; object-fit: contain; display: block; margin-bottom: 2px; }
        .name { font-weight: bold; font-size: 11pt; line-height: 1.15; }
        .meta { font-size: 9pt; color: #374151; margin-top: 3px; }
        .school { font-size: 7.5pt; color: #6b7280; margin-top: 4px; }
        @media print { .toolbar, .warning { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        {{ trans_choice('qr.stickers.printed', $count, ['count' => $count]) }}
        <button type="button" onclick="window.print()">{{ __('qr.stickers.print') }}</button>
    </div>
    @if ($needsReissue->isNotEmpty())
        <div class="warning">
            {{ __('qr.stickers.needs_reissue') }}
            {{ $needsReissue->map(fn ($s) => $s->full_name.' ('.$s->student_code.')')->implode(', ') }}
        </div>
    @endif
    @foreach ($pages as $page)
        <div class="sheet">
            @foreach ($page as $s)
                @if ($s === null)
                    <div></div>
                @else
                    <div class="sticker">
                        <div class="qr">
                            {!! $s['svg'] !!}
                            @if ($logoMode === 'QR_CENTER')<div class="logo"><img src="{{ $branding->logoUrl() }}" alt=""></div>@endif
                        </div>
                        <div>
                            @if ($logoMode === 'CORNER')<img class="corner-logo" src="{{ $branding->logoUrl() }}" alt="">@endif
                            <div class="name">{{ $s['student']->full_name }}</div>
                            <div class="meta">{{ __('students.fields.grade') }} {{ $s['student']->grade_name }} · {{ $s['student']->student_code }}</div>
                            <div class="school">{{ $school?->short_name ?? $school?->name }} · {{ __('app.name') }}</div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endforeach
</body>
</html>
