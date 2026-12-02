<?php

namespace App\Http\Controllers;

use App\Models\MealPrice;
use App\Models\Student;
use App\Models\TopUp;
use App\Services\Pos\MealService;
use App\Services\TopUps\TopUpService;
use App\Services\TopUps\TopUpShortcuts;
use App\Support\CurrentSchool;
use App\Support\DatabaseError;
use App\Support\Money;
use App\Support\SchoolTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Treasury: cash and transfer top-ups, approval and receipts. */
class TopUpController extends Controller
{
    public function __construct(private TopUpService $topUps) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['PENDING', 'APPROVED', 'REJECTED', 'VOIDED'])],
            'channel' => ['nullable', Rule::in(['CASH', 'TRANSFER', 'GATEWAY'])],
        ]);
        $topUps = TopUp::query()
            ->join('accounts', 'accounts.id', '=', 'top_ups.account_id')
            ->join('students', 'students.id', '=', 'accounts.student_id')
            ->select('top_ups.*', 'students.first_names', 'students.last_names', 'students.grade_name', 'students.student_code')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('top_ups.status', $v))
            ->when($filters['channel'] ?? null, fn ($q, $v) => $q->where('top_ups.channel', $v))
            ->orderByDesc('top_ups.created_at')->paginate(25)->withQueryString();

        return view('top-ups.index', ['topUps' => $topUps, 'filters' => $filters]);
    }

    public function create(Request $request): View
    {
        $student = $request->integer('student') ? Student::query()->withBalance()->find($request->integer('student')) : null;

        return view('top-ups.create', [
            'student' => $student,
            'price' => $this->currentPrice(),
            'shortcuts' => TopUpShortcuts::forSchool(app(CurrentSchool::class)->get(), SchoolTime::today()),
            'formKey' => (string) Str::uuid(),
        ]);
    }

    /** Student lookup for the treasury form (same search as the POS backup). */
    public function students(Request $request, MealService $meals): JsonResponse
    {
        return response()->json($meals->search((string) $request->query('q', '')));
    }

    /** Total for a quantity, formatted by Money (the browser never formats money). */
    public function quote(Request $request): JsonResponse
    {
        $qty = max(0, min(1000, $request->integer('quantity')));
        $price = $this->currentPrice();

        return response()->json(['total' => $price ? Money::format($qty * $price->price_minor, $price->currency_code) : null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'channel' => ['required', Rule::in(['CASH', 'TRANSFER'])],
            'transfer_reference' => ['nullable', 'required_if:channel,TRANSFER', 'prohibited_unless:channel,TRANSFER', 'string', 'min:3', 'max:60'],
            'receipt' => ['nullable', 'prohibited_unless:channel,TRANSFER', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:300'],
            'form_key' => ['required', 'uuid'],
        ], [], ['student_id' => __('top_ups.fields.student'), 'quantity' => __('top_ups.fields.quantity'),
            'transfer_reference' => __('top_ups.transfer.reference'), 'receipt' => __('top_ups.transfer.receipt')]);

        // A double click on "Register" must not create two top-ups.
        $cacheKey = 'top-up-form:'.app(CurrentSchool::class)->id().':'.$data['form_key'];
        if ($existing = Cache::get($cacheKey)) {
            return redirect()->route('top-ups.receipt', $existing);
        }

        $student = Student::query()->findOrFail($data['student_id']);
        try {
            $topUp = $this->topUps->createAtTreasury($student, (int) $data['quantity'], $data['channel'], $data['notes'] ?? null,
                $data['transfer_reference'] ?? null, $request->file('receipt'));
        } catch (QueryException $e) {
            return back()->withInput()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }
        Cache::put($cacheKey, $topUp->id, now()->addHours(2));

        return redirect()->route('top-ups.receipt', $topUp)->with('status_message', __(match (true) {
            $topUp->status === 'APPROVED' => 'top_ups.approved',
            $topUp->channel === 'TRANSFER' => 'top_ups.transfer.pending',
            default => 'top_ups.pending',
        }));
    }

    public function approve(TopUp $topUp): RedirectResponse
    {
        // A transfer is approved only by someone who checked it against the bank.
        abort_if($topUp->channel === 'TRANSFER' && Gate::denies('top_ups.verify_transfers'), 403);
        try {
            $this->topUps->approve($topUp);
        } catch (QueryException $e) {
            return back()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        $to = $topUp->channel === 'TRANSFER' ? redirect()->route('top-ups.transfers') : redirect()->route('top-ups.receipt', $topUp);

        return $to->with('status_message', __('top_ups.approved'));
    }

    /** "Transfers to verify": PENDING bank transfers, oldest first. */
    public function transfers(): View
    {
        $topUps = TopUp::query()
            ->join('accounts', 'accounts.id', '=', 'top_ups.account_id')
            ->join('students', 'students.id', '=', 'accounts.student_id')
            ->select('top_ups.*', 'students.first_names', 'students.last_names', 'students.grade_name', 'students.student_code')
            ->where('top_ups.channel', 'TRANSFER')->where('top_ups.status', 'PENDING')
            ->orderBy('top_ups.created_at')->get();

        return view('top-ups.transfers', ['topUps' => $topUps]);
    }

    public function reject(Request $request, TopUp $topUp): RedirectResponse
    {
        abort_unless($topUp->channel === 'TRANSFER', 404);
        $reason = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:300']], [],
            ['rejection_reason' => __('top_ups.transfer.rejection_reason')])['rejection_reason'];
        try {
            $this->topUps->reject($topUp, $reason);
        } catch (QueryException $e) {
            return back()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        return redirect()->route('top-ups.transfers')->with('status_message', __('top_ups.transfer.rejected'));
    }

    /** The proof of transfer, from the private disk. */
    public function transferReceipt(TopUp $topUp): StreamedResponse
    {
        abort_unless($topUp->receipt_path && Storage::disk('local')->exists($topUp->receipt_path), 404);

        return Storage::disk('local')->response($topUp->receipt_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function receipt(TopUp $topUp): View
    {
        return view('top-ups.receipt', $this->receiptData($topUp));
    }

    public function receiptPdf(TopUp $topUp): Response
    {
        return Pdf::loadView('top-ups.receipt-pdf', $this->receiptData($topUp))
            ->setPaper('letter', 'portrait')
            ->download(__('top_ups.receipt_file', ['number' => $topUp->id]).'.pdf');
    }

    private function receiptData(TopUp $topUp): array
    {
        $topUp->load(['account.student', 'createdBy', 'purchase']);

        return [
            'topUp' => $topUp,
            'student' => $topUp->account->student,
            'school' => app(CurrentSchool::class)->get(),
            'number' => str_pad((string) $topUp->id, 6, '0', STR_PAD_LEFT),
            'date' => SchoolTime::format($topUp->created_at),
            'unit' => Money::format((int) $topUp->unit_price_minor, $topUp->currency_code),
            'total' => Money::format((int) $topUp->total_amount_minor, $topUp->currency_code),
        ];
    }

    private function currentPrice(): ?MealPrice
    {
        $today = SchoolTime::today()->toDateString();

        return MealPrice::query()->where('valid_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $today))->first();
    }
}
