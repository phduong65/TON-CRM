<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payroll\PayslipAnswerRequest;
use App\Models\Branch;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use App\Models\PayrollBranchSetting;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayslipService;
use App\Support\TableSort;
use Illuminate\Http\Request;

/** Phiếu lương phía HR: phát, gửi email, xem, in, trả lời câu hỏi. */
class PayslipsController extends Controller
{
    private const NO_STORE = 'no-store, private';

    public function index(Request $request, PayrollAccess $scope, HrAccess $access)
    {
        $request->validate(['branch_id' => 'nullable|integer|min:1', 'period_id' => 'nullable|integer|min:1']);
        $visible = $scope->branchIds($request->user());
        $periodQuery = PayrollPeriod::query()->with('branch:id,name')->whereIn('status', ['approved', 'paid'])
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))
            ->withCount([
                'payslips as published_count' => fn ($q) => $q->whereNull('revoked_at'),
                'payslips as emailed_count' => fn ($q) => $q->whereNull('revoked_at')->whereNotNull('emailed_at'),
                'payslips as viewed_count' => fn ($q) => $q->whereNull('revoked_at')->whereNotNull('first_viewed_at'),
                'payslips as email_failed_count' => fn ($q) => $q->whereNull('revoked_at')->whereNotNull('email_error')->whereNull('emailed_at'),
                'lines as lines_count',
            ])->orderByDesc('period_start')->orderBy('branch_id');
        $periods = clone $periodQuery;
        TableSort::apply($periods, $request, [
            'month' => 'payroll_periods.period_start',
            'branch' => fn ($q, string $dir) => $q->orderBy(Branch::query()->select('branches.name')->whereColumn('branches.id', 'payroll_periods.branch_id'), $dir),
            'published_count' => 'published_count',
            'emailed_count' => 'emailed_count',
            'viewed_count' => 'viewed_count',
            'email_failed_count' => 'email_failed_count',
        ]);
        $periods = $periods->paginate(20)->withQueryString();

        $availableBranches = Branch::query()->whereIn('id', PayrollPeriod::query()->whereIn('status', ['approved', 'paid'])
            ->when($visible !== null, fn ($q) => $q->whereIn('branch_id', $visible))->select('branch_id'))->orderBy('name')->get(['id', 'name']);
        $selectedPeriod = null;
        if ($request->filled('period_id')) {
            $selectedPeriod = (clone $periodQuery)->whereKey($request->integer('period_id'))->firstOrFail();
            if ($request->filled('branch_id') && (int) $selectedPeriod->branch_id !== $request->integer('branch_id')) {
                abort(404);
            }
        }
        $selectedBranchId = $selectedPeriod?->branch_id ?? ($request->integer('branch_id') ?: $availableBranches->first()?->id);
        $availablePeriods = $selectedBranchId ? (clone $periodQuery)->where('branch_id', $selectedBranchId)->get() : collect();
        $selectedPeriod ??= $availablePeriods->first();
        $canViewPayroll = $selectedPeriod && $access->manages($request->user(), (int) $selectedPeriod->branch_id, 'view-payroll');
        $lines = $canViewPayroll ? $selectedPeriod->lines()->with(['payslip' => fn ($q) => $q->withCount(['questions as open_questions' => fn ($q) => $q->where('status', 'open')]), 'items'])->orderBy('employee_code')->get() : collect();
        $questionDays = $selectedPeriod ? PayrollBranchSetting::forBranch((int) $selectedPeriod->branch_id)->payslip_question_days : null;

        $questionQuery = PayslipQuestion::query()->where('status', 'open')
            ->whereHas('payslip', fn ($q) => $q->whereNull('revoked_at')->whereNotNull('payroll_line_id')->when($selectedPeriod, fn ($p) => $p->where('period_id', $selectedPeriod->id)))
            ->whereHas('payslip.period', fn ($q) => $q->when($visible !== null, fn ($w) => $w->whereIn('branch_id', $visible)))
            ->with(['employee:id,code,name', 'payslip:id,period_id'])->orderBy('id');
        $openQuestionCount = (clone $questionQuery)->count();
        $questions = $questionQuery->limit(50)->get();

        return response()->view('payslips.index', compact('periods', 'questions', 'openQuestionCount', 'availableBranches', 'availablePeriods', 'selectedPeriod', 'selectedBranchId', 'canViewPayroll', 'lines', 'questionDays'))->header('Cache-Control', self::NO_STORE);
    }

    public function show(Request $request, Payslip $payslip, HrAccess $access)
    {
        $payslip->load(['period.branch:id,name', 'line.items', 'employee:id,code,name,user_id', 'questions.answerer:id,name']);
        abort_unless($access->manages($request->user(), (int) $payslip->period->branch_id, 'view-payroll'), 403);
        abort_unless($payslip->line, 404);

        return response()->view('payslips.show', ['payslip' => $payslip, 'line' => $payslip->line, 'period' => $payslip->period,
            'canAnswer' => $access->manages($request->user(), (int) $payslip->period->branch_id, 'send-payslips')])->header('Cache-Control', self::NO_STORE);
    }

    public function publish(Request $request, PayrollPeriod $period, PayslipService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'send-payslips'), 403);
        $count = $service->publish($period, $request->user());

        $destination = $request->input('return_to') === 'payslips' ? route('payslips.index', ['period_id' => $period->id]) : route('payroll.show', ['period' => $period, 'tab' => 'payslips']);

        return redirect()->to($destination)->with('success', "Đã phát {$count} phiếu lương.");
    }

    public function email(Request $request, PayrollPeriod $period, PayslipService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'send-payslips'), 403);
        $r = $service->email($period, $request->user());

        $destination = $request->input('return_to') === 'payslips' ? route('payslips.index', ['period_id' => $period->id]) : route('payroll.show', ['period' => $period, 'tab' => 'payslips']);

        return redirect()->to($destination)
            ->with($r['failed'] > 0 ? 'warning' : 'success', "Đã gửi email {$r['sent']} phiếu, lỗi {$r['failed']} phiếu.");
    }

    public function printPeriod(Request $request, PayrollPeriod $period, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $period->branch_id, 'send-payslips'), 403);
        abort_unless(in_array($period->status, ['approved', 'paid'], true), 422, 'Chỉ in phiếu lương khi bảng lương đã được duyệt.');
        $lines = $period->lines()->with('items')->orderBy('employee_code')->get();

        return response()->view('payslips.print-period', ['period' => $period->load('branch:id,name'), 'lines' => $lines])->header('Cache-Control', self::NO_STORE);
    }

    public function answer(PayslipAnswerRequest $request, PayslipQuestion $question, PayslipService $service, HrAccess $access)
    {
        $question->load('payslip.period');
        abort_unless($access->manages($request->user(), (int) $question->payslip->period->branch_id, 'send-payslips'), 403);
        $service->answer($question, (string) $request->input('answer'), $request->user());

        return redirect()->route('payslips.show', $question->payslip_id)->with('success', 'Đã trả lời câu hỏi.');
    }
}
