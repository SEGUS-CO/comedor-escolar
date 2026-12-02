<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, sans-serif; color: #111827;">
    <h2 style="color: #047857;">{{ __('app.name') }} · {{ $school->name }}</h2>
    <p>{{ __('alerts.greeting', ['name' => $guardianName]) }}</p>
    <p>{{ trans_choice('alerts.body', $balance, ['student' => $student->full_name, 'count' => $balance]) }}</p>
    <p>{{ __('alerts.action') }}</p>
    <p style="font-size: 12px; color: #6b7280;">{{ __('alerts.footer') }}</p>
</body>
</html>
