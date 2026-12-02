<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\DatabaseError;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Balance adjustments and refunds from the student page (permission movements.adjust). */
class AdjustmentController extends Controller
{
    public function store(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['ADD', 'REMOVE', 'REFUND'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'key' => ['required', 'uuid'],
        ], [], ['quantity' => __('adjustments.quantity'), 'reason' => __('adjustments.reason')]);

        try {
            DB::transaction(fn () => $data['kind'] === 'REFUND'
                ? DB::selectOne('SELECT * FROM fn_refund(?, ?, ?, ?)', [$student->id, $data['quantity'], $data['reason'], $data['key']])
                : DB::selectOne('SELECT * FROM fn_adjust_balance(?, ?, ?, ?)',
                    [$student->id, $data['kind'] === 'ADD' ? $data['quantity'] : -$data['quantity'], $data['reason'], $data['key']]));
        } catch (QueryException $e) {
            return back()->withInput()->with('error_message', DatabaseError::message($e) ?? throw $e);
        }

        return redirect()->route('students.show', $student)->with('status_message', __('adjustments.done.'.$data['kind']));
    }
}
