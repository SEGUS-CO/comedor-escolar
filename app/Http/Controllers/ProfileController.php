<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Own profile: name and language. Accounts are never deleted (they are deactivated by the school). */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'locale' => ['nullable', Rule::in(config('app.supported_locales'))],
        ]);
        $request->user()->fill($data)->save();
        if (! empty($data['locale'])) {
            $request->session()->put('locale', $data['locale']);
        }

        return redirect()->route('profile.edit')->with('status', 'profile-updated');
    }
}
