<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** After login: the most useful screen for what the user may do. */
class HomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        foreach ([
            'reports.view' => 'dashboard',
            'pos.access' => 'pos.index',
            'top_ups.cash' => 'top-ups.create',
            'guardian_portal.access' => 'portal.index',
            'students.view' => 'students.index',
        ] as $permission => $route) {
            if (Gate::allows($permission) && \Route::has($route)) {
                return redirect()->route($route);
            }
        }

        return redirect()->route('profile.edit');
    }
}
