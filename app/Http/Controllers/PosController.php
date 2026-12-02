<?php

namespace App\Http\Controllers;

use App\Services\Pos\MealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Point of sale (full screen, tablet or till PC). Business errors come back as HTTP 200 with
 * status=error, so the screen can tell them apart from network failures (which it retries with the
 * SAME idempotency key).
 */
class PosController extends Controller
{
    public function __construct(private MealService $meals) {}

    public function index(): View
    {
        return view('pos.index', [
            'servedToday' => $this->meals->servedToday(),
            'canRegister' => Gate::allows('pos.register_meal'),
            'canReverse' => Gate::allows('movements.reverse_some'),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        return response()->json($this->meals->search((string) $request->query('q', '')));
    }

    public function stats(): JsonResponse
    {
        return response()->json(['served_today' => $this->meals->servedToday()]);
    }

    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:200', 'required_without:student_id'],
            'student_id' => ['nullable', 'integer', 'required_without:token'],
            'key' => ['required', 'uuid'],
        ]);

        return response()->json($this->meals->register($data['token'] ?? null,
            isset($data['student_id']) ? (int) $data['student_id'] : null, $data['key']));
    }

    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'movement_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'key' => ['required', 'uuid'],
        ]);

        return response()->json($this->meals->reverse((int) $data['movement_id'], $data['reason'], $data['key']));
    }
}
