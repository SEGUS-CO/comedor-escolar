<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Chooses the school to work in; SetCurrentSchool only accepts schools where the user holds a role. */
class SchoolSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->session()->put('school_id', (int) $request->validate(['school_id' => ['required', 'integer']])['school_id']);

        return redirect()->route('home');
    }
}
