<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payroll\PayslipQuestionRequest;
use App\Models\Payslip;
use App\Services\Hr\Payroll\PayslipService;
use Illuminate\Http\Request;

/** Phiếu lương của tôi. Truy vấn LUÔN theo nhân viên của tài khoản đang đăng nhập, không nhận id nhân viên từ request. */
class MyPayslipsController extends Controller
{
    private const NO_STORE = 'no-store, private';

    public function index(Request $request)
    {
        $employeeId = $request->user()->employee?->id;
        $payslips = $employeeId
            ? Payslip::query()->where('employee_id', $employeeId)->whereNull('revoked_at')->whereNotNull('payroll_line_id')->with('period:id,period_start')->orderByDesc('published_at')->orderByDesc('id')->get()
            : collect();

        return response()->view('my-payslips.index', ['payslips' => $payslips])->header('Cache-Control', self::NO_STORE);
    }

    public function show(Request $request, Payslip $payslip, PayslipService $service)
    {
        $this->own($request, $payslip, true);
        $payslip->load(['line.items', 'period.branch:id,name', 'employee:id,code,name,user_id', 'questions']);
        $service->recordView($payslip, $request->user());

        return response()->view('my-payslips.show', ['payslip' => $payslip, 'line' => $payslip->line, 'period' => $payslip->period])->header('Cache-Control', self::NO_STORE);
    }

    public function print(Request $request, Payslip $payslip, PayslipService $service)
    {
        $this->own($request, $payslip, true);
        $payslip->load(['line.items', 'period.branch:id,name', 'employee:id,code,name,user_id']);
        $service->recordView($payslip, $request->user());

        return response()->view('my-payslips.print', ['payslip' => $payslip, 'line' => $payslip->line, 'period' => $payslip->period])->header('Cache-Control', self::NO_STORE);
    }

    public function ask(PayslipQuestionRequest $request, Payslip $payslip, PayslipService $service)
    {
        $this->own($request, $payslip, false);
        $payslip->load('period');
        $service->ask($payslip, (string) $request->input('body'));

        return redirect()->route('my-payslips.show', $payslip)->with('success', 'Đã gửi câu hỏi tới bộ phận nhân sự.');
    }

    /** Không phải chủ phiếu (hoặc phiếu đã thu hồi khi cần) thì 404, không lộ sự tồn tại của phiếu. */
    private function own(Request $request, Payslip $payslip, bool $hideRevoked): void
    {
        $employeeId = $request->user()->employee?->id;
        abort_unless($employeeId && (int) $payslip->employee_id === (int) $employeeId, 404);
        abort_if($hideRevoked && ($payslip->isRevoked() || $payslip->payroll_line_id === null), 404);
    }
}
