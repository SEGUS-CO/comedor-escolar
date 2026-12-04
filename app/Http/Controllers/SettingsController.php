<?php

namespace App\Http\Controllers;

use App\Models\MealPrice;
use App\Models\School;
use App\Services\TopUps\TopUpShortcuts;
use App\Support\CurrentSchool;
use App\Support\DatabaseError;
use App\Support\Money;
use App\Support\SchoolTime;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** School settings: regional settings, meal prices, top-ups and payments, users and roles (identity: BrandingController). Each tab has its own permission. */
class SettingsController extends Controller
{
    public const SCHOOL_ROLES = ['school_admin', 'treasurer', 'cashier', 'guardian'];

    public function index(): RedirectResponse
    {
        foreach (['schools.manage' => 'settings.identity', 'settings.regional' => 'settings.regional', 'prices.manage' => 'settings.prices',
            'users.manage' => 'settings.users'] as $p => $r) {
            if (Gate::allows($p)) {
                return redirect()->route($r);
            }
        }
        abort(403);
    }

    public function regional(): View
    {
        return view('settings.regional', [
            'school' => app(CurrentSchool::class)->get(),
            'currencies' => DB::table('currencies')->where('active', true)->orderBy('display_order')->get(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'locked' => (bool) DB::selectOne('SELECT fn_school_has_money_records(?) AS v', [app(CurrentSchool::class)->id()])->v,
        ]);
    }

    public function updateRegional(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency_code' => ['required', 'string', 'size:3'],
            'default_locale' => ['required', Rule::in(config('app.supported_locales'))],
            'timezone' => ['required', 'timezone:all'],
            'low_balance_threshold_units' => ['required', 'integer', 'min:0', 'max:100'],
            'min_top_up_units' => ['required', 'integer', 'min:1', 'max:200'],
            'service_starts_at' => ['nullable', 'date_format:H:i', 'required_with:service_ends_at'],
            'service_ends_at' => ['nullable', 'date_format:H:i', 'required_with:service_starts_at', 'after:service_starts_at'],
        ], [], __('settings.regional_fields'));
        try {
            app(CurrentSchool::class)->get()->update($data);
        } catch (QueryException $e) {
            return back()->withInput()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        return redirect()->route('settings.regional')->with('status_message', __('settings.saved'));
    }

    /** Who pays the gateway commission, and the top-up shortcuts. */
    public function payments(): View
    {
        $school = app(CurrentSchool::class)->get();

        return view('settings.payments', [
            'school' => $school,
            'shortcuts' => TopUpShortcuts::configured($school),
            'preview' => TopUpShortcuts::forSchool($school, SchoolTime::today()),
            'max' => TopUpShortcuts::MAX,
        ]);
    }

    public function updatePayments(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gateway_fee_mode' => ['required', Rule::in([School::FEE_SCHOOL_ABSORBS, School::FEE_GUARDIAN_PAYS])],
            'defaults' => ['nullable', 'boolean'],
            'shortcuts' => ['nullable', 'array', 'max:'.TopUpShortcuts::MAX],
            'shortcuts.*.label' => ['nullable', 'string', 'max:40'],
            'shortcuts.*.kind' => ['required', Rule::in(['UNITS', TopUpShortcuts::REST_OF_MONTH])],
            'shortcuts.*.units' => ['nullable', 'integer', 'min:1', 'max:1000'],   // empty UNITS row = unused
        ], [], __('settings.payments_fields'));

        $list = collect($data['shortcuts'] ?? [])
            ->filter(fn ($s) => $s['kind'] === TopUpShortcuts::REST_OF_MONTH || ! empty($s['units']))
            ->map(fn ($s) => array_filter([
                'label' => trim((string) ($s['label'] ?? '')) ?: null,
                'units' => $s['kind'] === 'UNITS' ? (int) $s['units'] : null,
                'kind' => $s['kind'] === TopUpShortcuts::REST_OF_MONTH ? TopUpShortcuts::REST_OF_MONTH : null,
            ], fn ($v) => $v !== null))->values()->all();

        app(CurrentSchool::class)->get()->update([
            'gateway_fee_mode' => $data['gateway_fee_mode'],
            'top_up_shortcuts' => ($data['defaults'] ?? false) || $list === [] ? null : $list,
        ]);

        return redirect()->route('settings.payments')->with('status_message', __('settings.saved'));
    }

    public function prices(): View
    {
        return view('settings.prices', [
            'prices' => MealPrice::query()->orderByDesc('valid_from')->get(),
            'school' => app(CurrentSchool::class)->get(),
        ]);
    }

    /** A new price closes the open one the day it starts: [valid_from, valid_until) never overlap. */
    public function storePrice(Request $request): RedirectResponse
    {
        $school = app(CurrentSchool::class)->get();
        $data = $request->validate([
            'price' => ['required', 'string', 'max:30'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
        ], [], ['price' => __('settings.price'), 'valid_from' => __('settings.valid_from')]);
        try {
            $minor = Money::parse($data['price'], $school->currency_code);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['price' => $e->getMessage()]);
        }
        if ($minor <= 0) {
            return back()->withInput()->withErrors(['price' => __('money.invalid_amount')]);
        }
        try {
            DB::transaction(function () use ($school, $minor, $data) {
                DB::update('UPDATE meal_prices SET valid_until = ? WHERE valid_until IS NULL AND valid_from < ?', [$data['valid_from'], $data['valid_from']]);
                MealPrice::query()->create(['school_id' => $school->id, 'price_minor' => $minor, 'valid_from' => $data['valid_from']]);
            });
        } catch (QueryException $e) {
            $message = $e->getCode() === '23P01' ? __('settings.price_overlap') : (DatabaseError::message($e) ?? throw $e);

            return back()->withInput()->with('error_message', $message);
        }

        return redirect()->route('settings.prices')->with('status_message', __('settings.price_saved'));
    }

    public function users(): View
    {
        $rows = DB::select(
            'SELECT u.id, u.name, u.email, u.active, ur.id AS user_role_id, r.code AS role
               FROM user_roles ur JOIN users u ON u.id = ur.user_id JOIN roles r ON r.id = ur.role_id
              WHERE ur.school_id = ? AND ur.revoked_at IS NULL ORDER BY u.name, r.display_order',
            [app(CurrentSchool::class)->id()]);

        return view('settings.users', ['users' => collect($rows)->groupBy('id'), 'roles' => self::SCHOOL_ROLES]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'name' => ['required', 'string', 'max:150'],
            'role' => ['required', Rule::in(self::SCHOOL_ROLES)],
        ], [], __('settings.user_fields'));
        try {
            DB::transaction(fn () => DB::selectOne('SELECT fn_create_school_user(?, ?, ?) AS id', [$data['email'], $data['name'], $data['role']]));
        } catch (QueryException $e) {
            return back()->withInput()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        return redirect()->route('settings.users')->with('status_message', __('settings.user_created', ['email' => Str::lower($data['email'])]));
    }

    public function revokeRole(int $userRole): RedirectResponse
    {
        $row = DB::table('user_roles')->where('id', $userRole)->where('school_id', app(CurrentSchool::class)->id())->whereNull('revoked_at')->first();
        abort_if($row === null, 404);
        if ((int) $row->user_id === (int) auth()->id()) {
            return back()->with('error_message', __('settings.cannot_revoke_self'));
        }
        DB::update('UPDATE user_roles SET revoked_at = now(), revoked_by = ?, updated_by = ? WHERE id = ?', [auth()->id(), auth()->id(), $userRole]);

        return back()->with('status_message', __('settings.role_revoked'));
    }
}
