<?php

namespace App\Http\Controllers;

use App\Models\PayrollPayoutLine;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\PayoutService;
use Illuminate\Http\Request;

/** Ghi nhận từng người đã nhận tiền mặt. */
class PayoutLinesController extends Controller
{
    public function received(Request $request, PayrollPayoutLine $line, PayoutService $service, HrAccess $access)
    {
        $line->load('batch:id,branch_id');
        abort_unless($access->manages($request->user(), (int) $line->batch->branch_id, 'create-payouts'), 403);
        $service->received($line, $request->boolean('received', true), $request->user());

        return redirect()->route('payouts.show', $line->batch_id);
    }
}
