<?php

namespace App\Http\Controllers;

use App\Services\Branding\LogoStore;
use App\Support\Branding;
use App\Support\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** Settings → Identity and contact (permission schools.manage): name, logo, colors, font, sticker logo, contact, messages. */
class BrandingController extends Controller
{
    public function edit(): View
    {
        $school = app(CurrentSchool::class)->get();

        return view('settings.identity', [
            'school' => $school,
            'branding' => Branding::forSchool($school),
            'fonts' => Branding::FONTS,
            'stickerModes' => Branding::STICKER_LOGO,
        ]);
    }

    public function update(Request $request, LogoStore $logos): RedirectResponse
    {
        $hex = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'short_name' => ['nullable', 'string', 'max:40'],
            'motto' => ['nullable', 'string', 'max:150'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=5000,max_height=5000'],
            'remove_logo' => ['nullable', 'boolean'],
            'brand_primary_color' => $hex,
            'brand_accent_color' => $hex,
            'brand_font' => ['required', Rule::in(Branding::FONTS)],
            'sticker_logo' => ['required', Rule::in(Branding::STICKER_LOGO)],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_address' => ['nullable', 'string', 'max:200'],
            'website_url' => ['nullable', 'url:http,https', 'max:200'],
            'portal_welcome' => ['nullable', 'string', 'max:500'],
            'login_message' => ['nullable', 'string', 'max:300'],
        ], [], __('settings.identity.fields'));

        $school = app(CurrentSchool::class)->get();
        foreach (['brand_primary_color', 'brand_accent_color'] as $c) {
            $data[$c] = isset($data[$c]) ? strtolower($data[$c]) : null;
        }
        if ($request->hasFile('logo')) {
            try {
                $data['logo_path'] = $logos->store($school, $request->file('logo'));
            } catch (InvalidArgumentException $e) {
                return back()->withInput()->withErrors(['logo' => $e->getMessage()]);
            }
        } elseif ($data['remove_logo'] ?? false) {
            $logos->delete($school->logo_path);
            $data['logo_path'] = null;
        }
        unset($data['logo'], $data['remove_logo']);

        $school->update($data);

        return redirect()->route('settings.identity')->with('status_message', __('settings.saved'));
    }
}
