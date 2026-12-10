<?php

namespace App\Http\Controllers;

use App\Http\Requests\LockStaffAccountRequest;
use App\Http\Requests\ProvisionStaffAccountsRequest;
use App\Models\Employee;
use App\Support\TableSort;
use App\Models\Team;
use App\Services\Hr\Accounts\AccountActionException;
use App\Services\Hr\Accounts\StaffAccountService;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;

/** Cấp tài khoản đăng nhập cho nhân viên hàng loạt, theo dõi trạng thái, gửi lại link mời, khóa / mở khóa. */
class StaffAccountsController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request, HrAccess $hr, StaffAccountService $service)
    {
        $user = $request->user();
        $scope = $hr->employees($user)->select('id');
        // Nhân viên đã nghỉ mà chưa từng có tài khoản thì không cần xuất hiện ở đây.
        $base = fn () => Employee::query()->whereIn('employees.id', $scope)
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->where(fn ($q) => $q->whereNotNull('employees.user_id')->orWhere('employees.is_active', true));

        $counts = $base()->selectRaw(StaffAccountService::STATE_SQL.' as account_state, COUNT(*) as total')
            ->groupBy('account_state')->pluck('total', 'account_state');

        $status = array_key_exists((string) $request->query('status'), StaffAccountService::STATES) ? $request->query('status') : null;
        $search = trim((string) $request->query('search', ''));
        $teamId = $request->integer('team_id') ?: null;

        $employeesQuery = $base()->select(['employees.*'])
            ->with(['user:id,name,email,status,last_login_at,must_change_password,password_set_at,invited_at,provisioned_at', 'team:id,name', 'branch:id,name', 'position:id,name'])
            ->when($status, fn ($q) => $q->whereRaw('('.StaffAccountService::STATE_SQL.') = ?', [$status]))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.mb_substr($search, 0, 100).'%';
                $q->where(fn ($w) => $w->where('employees.name', 'like', $like)->orWhere('employees.code', 'like', $like)->orWhere('employees.email', 'like', $like));
            })
            ->when($teamId, fn ($q) => $q->where('employees.team_id', $teamId))
            ->orderBy('employees.name')->orderBy('employees.id');
        TableSort::apply($employeesQuery, $request, [
            'name' => 'employees.name',
            'email' => fn ($q, $dir) => $q->orderByRaw('COALESCE(users.email, employees.email) '.$dir),
            'state' => fn ($q, $dir) => $q->orderByRaw('('.StaffAccountService::STATE_SQL.') '.$dir),
            'last_login_at' => 'users.last_login_at',
        ]);
        $employees = $employeesQuery->paginate(self::PER_PAGE)->withQueryString();

        $states = $employees->getCollection()->mapWithKeys(fn (Employee $e) => [$e->id => $service->statusOf($e)]);
        $teams = Team::query()->whereIn('id', $hr->employees($user)->whereNotNull('team_id')->select('team_id'))->orderBy('name')->get(['id', 'name']);
        $roleLabels = ['staff' => 'Nhân viên', 'team_leader' => 'Trưởng nhóm'];

        return view('staff-accounts.index', compact('employees', 'states', 'counts', 'status', 'search', 'teamId', 'teams', 'roleLabels'));
    }

    public function provision(ProvisionStaffAccountsRequest $request, HrAccess $hr, StaffAccountService $service)
    {
        $ids = array_values(array_unique(array_map('intval', $request->validated('employee_ids'))));
        $employees = $hr->employees($request->user())->whereIn('id', $ids)->get();
        // Có nhân viên ngoài phạm vi quản lý (hoặc không tồn tại): từ chối cả yêu cầu, không cấp một phần.
        abort_if($employees->count() !== count($ids), 403);

        try {
            $result = $service->provision($request->user(), $employees, $request->validated('role'));
        } catch (AccountActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('staff-accounts.index');
        $notes = collect($result['skipped'])->map(fn ($s) => $s['employee']->code.' — '.$s['employee']->name.': '.$s['reason']);
        if ($result['mail_failed'] > 0) {
            $notes->push("{$result['mail_failed']} email mời chưa gửi được — dùng nút \"Gửi lại link\" sau khi kiểm tra cấu hình email.");
        }

        if ($result['created'] === 0) {
            return $redirect->with('error', 'Không cấp được tài khoản nào. '.$notes->take(8)->implode(' | '));
        }
        $message = "Đã cấp {$result['created']} tài khoản và gửi email mời đặt mật khẩu.";
        if ($notes->isNotEmpty()) {
            $more = $notes->count() > 8 ? ' | … và '.($notes->count() - 8).' mục khác' : '';

            return $redirect->with('warning', $message.' Lưu ý: '.$notes->take(8)->implode(' | ').$more);
        }

        return $redirect->with('success', $message);
    }

    public function invite(Request $request, Employee $employee, HrAccess $hr, StaffAccountService $service)
    {
        $hr->employee($request->user(), $employee);
        try {
            $service->invite($request->user(), $employee);
        } catch (AccountActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Đã gửi lại link đặt mật khẩu cho '.$employee->name.'.');
    }

    public function lock(LockStaffAccountRequest $request, Employee $employee, HrAccess $hr, StaffAccountService $service)
    {
        $hr->employee($request->user(), $employee);
        try {
            $changed = $service->lock($request->user(), $employee, $request->validated('reason'));
        } catch (AccountActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $changed ? 'Đã khóa tài khoản của '.$employee->name.' và đăng xuất mọi phiên đang mở.' : 'Tài khoản của '.$employee->name.' đã bị khóa từ trước.');
    }

    public function unlock(Request $request, Employee $employee, HrAccess $hr, StaffAccountService $service)
    {
        $hr->employee($request->user(), $employee);
        try {
            $changed = $service->unlock($request->user(), $employee);
        } catch (AccountActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $changed ? 'Đã mở khóa tài khoản của '.$employee->name.'.' : 'Tài khoản của '.$employee->name.' không bị khóa.');
    }
}
