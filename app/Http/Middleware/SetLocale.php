<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\User;
use App\Support\CurrentSchool;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * UI language: users.locale -> language chosen in the session (selector, before login) -> schools.default_locale -> 'en'.
 *
 * Must run AFTER the middleware that sets CurrentSchool (Phase 1), so the school's default applies.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::resolve($request->user(), app(CurrentSchool::class)->get());
        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    public static function resolve(?User $user, ?School $school): string
    {
        $supported = config('app.supported_locales');

        $sessionLocale = app()->bound('session') && request()->hasSession() ? request()->session()->get('locale') : null;

        foreach ([$user?->locale, $sessionLocale, $school?->default_locale] as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }
            if (in_array($candidate, $supported, true)) {
                return $candidate;
            }
            $language = strtolower(strtok($candidate, '_-'));   // es_CO -> es
            if (in_array($language, $supported, true)) {
                return $language;
            }
        }

        return 'en';
    }
}
