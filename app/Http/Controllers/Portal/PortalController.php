<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Models\Guardian;
use App\Models\MealPrice;
use App\Models\Student;
use App\Services\Payments\PaymentService;
use App\Services\TopUps\TopUpShortcuts;
use App\Support\CurrentSchool;
use App\Support\DatabaseError;
use App\Support\Money;
use App\Support\SchoolTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Guardian portal (mobile first). A guardian only ever sees the students linked to their own
 * guardian record(s) in the current school: every action checks it.
 */
class PortalController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(): View
    {
        return view('portal.index', ['students' => $this->myStudents(), 'school' => app(CurrentSchool::class)->get()]);
    }

    public function student(int $student): View
    {
        $s = $this->myStudent($student);

        return view('portal.student', ['student' => $s, 'movements' => $s->movements()->with('topUp')->paginate(15)]);
    }

    public function buy(int $student): View
    {
        $s = $this->myStudent($student);
        $school = app(CurrentSchool::class)->get();
        $gateway = $this->payments->gateway();

        return view('portal.buy', [
            'student' => $s,
            'school' => $school,
            'price' => $this->price(),
            'gatewaySupported' => $gateway->supportsCurrency($school->currency_code),
            'gatewayCode' => $gateway->code(),
            'shortcuts' => collect(TopUpShortcuts::forSchool($school, SchoolTime::today()))
                ->filter(fn ($s) => $s['units'] >= $school->min_top_up_units)->unique('units')->values(),
        ]);
    }

    /** Total and commission for a quantity, formatted by Money. */
    public function quote(Request $request, int $student): JsonResponse
    {
        $this->myStudent($student);
        $price = $this->price();
        $qty = max(0, min(1000, $request->integer('quantity')));
        if (! $price) {
            return response()->json(['total' => null, 'fee' => null, 'charged' => null]);
        }
        $a = $this->payments->amounts(app(CurrentSchool::class)->get(), $qty * (int) $price->price_minor);

        return response()->json([
            'total' => Money::format($a['meals'], $price->currency_code),
            'fee' => Money::format($a['fee'], $price->currency_code),
            'charged' => Money::format($a['charged'], $price->currency_code),
        ]);
    }

    public function pay(Request $request, int $student): RedirectResponse
    {
        $s = $this->myStudent($student);
        $school = app(CurrentSchool::class)->get();
        $quantity = (int) $request->validate([
            'quantity' => ['required', 'integer', 'min:'.$school->min_top_up_units, 'max:1000'],
        ], [], ['quantity' => __('top_ups.fields.quantity')])['quantity'];

        $gateway = $this->payments->gateway();
        if (! $gateway->supportsCurrency($school->currency_code)) {
            return back()->with('error_message', __('portal.gateway_unsupported'));
        }
        $guardian = $this->myGuardians()->first(fn (Guardian $g) => $g->students->contains('id', $s->id));
        try {
            $payment = $this->payments->start($s, $guardian, $quantity);
        } catch (QueryException $e) {
            return back()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        return redirect()->away($gateway->checkoutUrl($payment, route('portal.payment', $payment->reference)));
    }

    /** Where the gateway sends the guardian back: shows the payment status. */
    public function payment(string $reference): View
    {
        $payment = GatewayPayment::query()->where('reference', $reference)->firstOrFail();
        $topUp = $payment->topUp()->with('account.student')->firstOrFail();
        $this->myStudent($topUp->account->student_id);

        return view('portal.payment', ['payment' => $payment, 'topUp' => $topUp, 'student' => $topUp->account->student]);
    }

    /** @return Collection<int, Guardian> */
    private function myGuardians(): Collection
    {
        return Guardian::query()->where('user_id', auth()->id())->where('active', true)->with('students')->get();
    }

    private function myStudents(): Collection
    {
        $ids = $this->myGuardians()->flatMap(fn (Guardian $g) => $g->students->pluck('id'))->unique();

        return Student::query()->withBalance()->visible()->whereIn('students.id', $ids)->orderBy('students.first_names')->get();
    }

    private function myStudent(int $id): Student
    {
        return $this->myStudents()->firstWhere('id', $id) ?? abort(404);
    }

    private function price(): ?MealPrice
    {
        $today = SchoolTime::today()->toDateString();

        return MealPrice::query()->where('valid_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $today))->first();
    }
}
