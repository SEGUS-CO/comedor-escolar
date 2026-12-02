<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\CurrentSchool;
use App\Support\DatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant middleware: picks the school of this request and sets the database context
 * (app.school_id + audit data). Runs after the session (and after ResetDatabaseContext) and BEFORE
 * SetLocale. app.user_id is already set by App\Auth\DatabaseUserProvider when the user is resolved.
 *
 * The school is the one chosen in the session (school switcher) if the user holds a role there, or
 * the first one. A platform admin may choose any school (ARCHITECTURE §2).
 */
class SetCurrentSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }
        if (! $user->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        DatabaseContext::setUser((int) $user->id);   // normally set by the auth provider already; idempotent
        DatabaseContext::setAudit($user->email, $request->ip(), $request->userAgent());

        $allowed = $user->schoolIds();
        $chosen = (int) $request->session()->get('school_id');
        $schoolId = $allowed->contains($chosen) ? $chosen : $allowed->first();
        if ($schoolId === null && $user->isPlatformAdmin()) {
            $schoolId = $chosen ?: School::query()->orderBy('id')->value('id');   // all schools visible to them
        }

        if ($schoolId !== null) {
            DatabaseContext::setSchool((int) $schoolId);
            app(CurrentSchool::class)->set(School::query()->find($schoolId));
            $request->session()->put('school_id', (int) $schoolId);
        }

        return $next($request);
    }
}
