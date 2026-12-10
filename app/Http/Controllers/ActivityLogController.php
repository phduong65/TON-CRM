<?php

namespace App\Http\Controllers;

use App\Support\TableSort;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public const PAYROLL_LOGS = ['payroll', 'insurance'];

    public function index(Request $request)
    {
        // Nhật ký lương và bảo hiểm chỉ hiện với người có quyền xem thiết lập/dữ liệu lương.
        $user = $request->user();
        // Tách theo log_name: log 'payroll' cần quyền xem lương, log 'insurance' cần view-insurance (quyền nhóm này không mở nhóm kia).
        $hidden = [];
        if (! $user->canany(['view-payroll-settings', 'view-payroll-staffing', 'view-payroll', 'view-payouts'])) {
            $hidden[] = 'payroll';
        }
        if (! $user->can('view-insurance')) {
            $hidden[] = 'insurance';
        }
        $canSeePayroll = count($hidden) < count(self::PAYROLL_LOGS);
        // Phạm vi chi nhánh dùng chung quy tắc với màn hình lương (PayrollAccess): null = mọi chi nhánh, mảng rỗng = không chi nhánh nào.
        $scopeIds = app(\App\Services\Hr\Payroll\PayrollAccess::class)->branchIds($user);

        $query = Activity::with('causer')
            ->when($hidden, fn ($q) => $q->where(fn ($w) => $w->whereNull('log_name')->orWhereNotIn('log_name', $hidden)))
            // Người chỉ có phạm vi chi nhánh: log lương/bảo hiểm chỉ hiện khi properties.branch_id đúng chi nhánh của họ;
            // log không gắn chi nhánh chỉ dành cho người có manage-hr-all-branches.
            ->when($canSeePayroll && $scopeIds !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('log_name')->orWhereNotIn('log_name', self::PAYROLL_LOGS)
                ->orWhere(fn ($p) => $scopeIds !== [] ? $p->whereIn('log_name', self::PAYROLL_LOGS)->where(fn ($b) => collect($scopeIds)->each(fn ($id) => $b->orWhere('properties->branch_id', (int) $id))) : $p->whereRaw('1 = 0'))))
            ;

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('description', 'like', "%$s%")
                  ->orWhereHas('causer', fn($cq) => $cq->where('name', 'like', "%$s%"));
            });
        }

        if ($request->filled('event')) {
            $query->where('log_name', $request->event);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        TableSort::apply($query, $request, [
            'created_at' => 'activity_log.created_at',
            'causer' => fn($q, $d) => $q->orderBy(\App\Models\User::select('name')->whereColumn('users.id', 'activity_log.causer_id')->limit(1), $d),
            'log_name' => 'activity_log.log_name',
            'description' => 'activity_log.description',
        ], 'created_at', 'desc');

        $activities = $query->paginate(30)->withQueryString();
        $eventTypes = Activity::distinct()->pluck('log_name')->reject(fn ($name) => in_array($name, $hidden, true))->sort()->values();

        return view('activity.index', compact('activities', 'eventTypes'));
    }
}
