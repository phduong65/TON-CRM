<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reviews\AssignCustomerReviewRequest;
use App\Http\Requests\Reviews\VoidCustomerReviewRequest;
use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\Employee;
use App\Models\Team;
use App\Services\Reviews\CustomerReviewScoringService;
use App\Services\Reviews\ReviewAccess;
use App\Support\TableSort;
use App\Services\Reviews\ReviewAttributionResolver;
use Illuminate\Support\Facades\Validator;
use DomainException;
use Illuminate\Http\Request;

/**
 * Quản trị đánh giá khách (tích hợp PSS → n8n → P-CRM): danh sách, chi tiết, huỷ, gán nhân viên.
 * Nghiệp vụ nằm ở CustomerReviewScoringService; controller chỉ lọc, hiển thị và chuyển lỗi nghiệp vụ thành flash.
 */
class CustomerReviewsController extends Controller
{
    public const SENTIMENTS = ['good' => 'Tốt', 'neutral' => 'Trung bình', 'bad' => 'Xấu', 'no_scan' => 'Không quét'];

    public const STATUSES = [
        'scored'             => 'Đã tính điểm',
        'recorded_no_points' => 'Ghi nhận (0 điểm)',
        'unassigned'         => 'Chưa quy lỗi',
        'duplicate_session'  => 'Trùng phiên',
        'voided'             => 'Đã huỷ',
    ];

    public function __construct(private readonly ReviewAccess $access)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $validator = Validator::make($request->query(), [
            'branch_id'   => 'nullable|integer',
            'month'       => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'date'        => 'nullable|date_format:Y-m-d',
            'sentiment'   => 'nullable|in:' . implode(',', array_keys(self::SENTIMENTS)),
            'status'      => 'nullable|in:' . implode(',', array_keys(self::STATUSES)),
            'employee_id' => 'nullable|integer',
            'reason'      => 'nullable|string|max:20',
        ]);
        // Tham số lọc sai giá trị: bỏ qua tham số đó và báo ngay trên trang (không redirect).
        $filterErrors = $validator->fails() ? $validator->errors()->all() : [];
        $filters = array_diff_key($request->query(), $validator->errors()->messages());
        $filters = collect($filters)->only(['branch_id', 'month', 'date', 'sentiment', 'status', 'employee_id', 'reason'])->all();

        $query = CustomerReview::query()
            ->select([
                'id', 'reference_code', 'branch_id', 'branch_code_raw', 'source', 'rating', 'sentiment',
                'reason_category', 'table_label', 'occurred_at', 'business_date', 'status', 'points_total', 'capped',
            ])
            ->with([
                'branch:id,name,code',
                'effects:id,customer_review_id,employee_id,kind,points',
                'effects.employee:id,name,code',
            ]);

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }
        if (! empty($filters['date'])) {
            $query->whereDate('business_date', $filters['date']);
        } elseif (! empty($filters['month'])) {
            $start = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $filters['month'] . '-01')->startOfMonth();
            $query->whereDate('business_date', '>=', $start->toDateString())
                ->whereDate('business_date', '<=', $start->copy()->endOfMonth()->toDateString());
        }
        if (! empty($filters['sentiment'])) {
            $query->where('sentiment', $filters['sentiment']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['reason'])) {
            $query->where('reason_category', $filters['reason']);
        }
        if (! empty($filters['employee_id'])) {
            $employeeId = (int) $filters['employee_id'];
            $query->whereHas('effects', fn ($q) => $q->where('employee_id', $employeeId)->where('points', '!=', 0));
        }

        $this->access->scope($query, $user);
        TableSort::apply($query, $request, [
            'reference_code' => 'customer_reviews.reference_code',
            'occurred_at' => 'customer_reviews.occurred_at',
            'branch' => fn($q, $d) => $q->orderBy(Branch::select('name')->whereColumn('branches.id', 'customer_reviews.branch_id')->limit(1), $d),
            'rating' => 'customer_reviews.rating',
            'reason' => 'customer_reviews.reason_category',
            'points' => 'customer_reviews.points_total',
            'status' => 'customer_reviews.status',
        ], 'occurred_at', 'desc');
        $reviews = $query->paginate(20)->withQueryString();

        $unassignedCount = $this->access->scope(CustomerReview::where('status', CustomerReview::STATUS_UNASSIGNED), $user)->count();
        $branches = $this->access->branches($user);
        $branchIds = $this->access->branchIds($user);
        $employees = Employee::where('is_active', true)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderBy('name')->get(['id', 'name', 'code', 'branch_id', 'team_id', 'employment_type']);

        return view('customer-reviews.index', [
            'reviews'         => $reviews,
            'branches'        => $branches,
            'employees'       => $employees,
            'unassignedCount' => $unassignedCount,
            'filterErrors'    => $filterErrors,
            'sentiments'      => self::SENTIMENTS,
            'statuses'        => self::STATUSES,
            'reasons'         => CustomerReviewScoringService::REASON_LABELS,
        ]);
    }

    public function show(CustomerReview $customerReview, CustomerReviewScoringService $scoring)
    {
        abort_unless($this->access->canAccess(auth()->user(), $customerReview), 403, 'Đánh giá thuộc chi nhánh khác.');

        $customerReview->load([
            'branch:id,name,code',
            'voidedBy:id,name',
            'effects.employee:id,name,code',
            'effects.team:id,name',
            'effects.penalty:id,code,status',
            'effects.reward:id,code,status',
        ]);

        $canAssign = $customerReview->status === CustomerReview::STATUS_UNASSIGNED
            && $scoring->canApplyPoints($customerReview)
            && auth()->user()->can('manage-customer-reviews');

        $assignable = collect();
        $assignableTeams = collect();
        $onShiftByTeam = collect();
        if ($canAssign) {
            // Chỉ gợi ý NV cùng chi nhánh (nếu review có chi nhánh) và không thuộc diện miễn chấm điểm; service kiểm lại.
            $assignable = Employee::with('user.roles')
                ->where('is_active', true)
                ->when($customerReview->branch_id, fn ($q) => $q->where('branch_id', $customerReview->branch_id))
                ->orderBy('name')
                ->get()
                ->reject(fn (Employee $e) => $e->isExemptFromScoring())
                ->values();
            $assignableTeams = Team::query()->with('branch:id,name')->where('is_active', true)
                ->when($customerReview->branch_id, fn ($q) => $q->where('branch_id', $customerReview->branch_id))
                ->orderBy('name')->get();
            if ($customerReview->branch && $customerReview->occurred_at) {
                $onShiftByTeam = collect(app(ReviewAttributionResolver::class)->onShiftMembers(
                    $customerReview->branch, $assignableTeams->pluck('id')->all(), $customerReview->occurred_at
                ))->groupBy('team_id');
            }
        }

        return view('customer-reviews.show', [
            'review'     => $customerReview,
            'canAssign'  => $canAssign,
            'assignable' => $assignable,
            'assignableTeams' => $assignableTeams,
            'onShiftByTeam' => $onShiftByTeam,
            'sentiments' => self::SENTIMENTS,
            'statuses'   => self::STATUSES,
            'reasons'    => CustomerReviewScoringService::REASON_LABELS,
        ]);
    }

    public function void(VoidCustomerReviewRequest $request, CustomerReview $customerReview, CustomerReviewScoringService $service)
    {
        try {
            $service->void($customerReview, $request->user(), trim((string) $request->validated('reason')));
        } catch (DomainException $e) {
            return redirect()->route('customer-reviews.show', $customerReview)->with('error', $e->getMessage());
        }

        return redirect()->route('customer-reviews.show', $customerReview)
            ->with('success', 'Đã huỷ đánh giá ' . $customerReview->reference_code . ' và hoàn điểm các phiếu liên quan.');
    }

    public function assign(AssignCustomerReviewRequest $request, CustomerReview $customerReview, CustomerReviewScoringService $service)
    {
        try {
            $service->assign($customerReview, array_map('intval', $request->validated('employee_ids', [])), $request->user(), array_map('intval', $request->validated('team_ids', [])));
        } catch (DomainException $e) {
            // withErrors cho modal gán (khi còn hiển thị) + flash error ngoài modal (khi review đã không còn chờ gán,
            // ví dụ người khác vừa gán xong nên modal không render).
            return redirect()->route('customer-reviews.show', $customerReview)
                ->withInput()
                ->withErrors([$request->input('assignment_target') === 'teams' ? 'team_ids' : 'employee_ids' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('customer-reviews.show', $customerReview)
            ->with('success', 'Đã gán và áp điểm cho đánh giá ' . $customerReview->reference_code . '.');
    }
}
