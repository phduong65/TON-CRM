<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLocation;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Penalty;
use App\Models\Position;
use App\Models\Regulation;
use App\Models\Reward;
use App\Models\RewardCategory;
use App\Models\RewardType;
use App\Models\Shift;
use App\Models\Team;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Xoá nhiều bản ghi cùng lúc trên các trang danh sách.
 *
 * Không tự viết lại logic xoá: với từng id, gọi lại đúng `destroy()` của controller module đó
 * để giữ nguyên mọi quy tắc nghiệp vụ (VD phiếu phạt chỉ xoá khi đang chờ duyệt, không xoá tài
 * khoản đang đăng nhập, vô hiệu hoá vs xoá vĩnh viễn...), audit log và dọn dẹp file đính kèm.
 * Mục nào bị destroy() từ chối (flash 'error' hoặc abort 4xx) được đếm là thất bại và báo lại.
 */
class BulkDeleteController extends Controller
{
    public const MAX_ITEMS = 500;

    /**
     * module => [model, controller, permission, label, hasDeleteType]
     * hasDeleteType: destroy() đọc `_delete_type` (permanent = xoá hẳn, khác = vô hiệu hoá).
     */
    public const MODULES = [
        'employees'            => [Employee::class, EmployeesController::class, 'delete-employees', 'nhân viên', true],
        'teams'                => [Team::class, TeamsController::class, 'delete-teams', 'đội nhóm', true],
        'branches'             => [Branch::class, BranchesController::class, 'delete-branches', 'chi nhánh', true],
        'positions'            => [Position::class, PositionsController::class, 'delete-positions', 'chức danh', false],
        'violations'           => [Violation::class, ViolationsController::class, 'delete-violations', 'vi phạm', false],
        'penalties'            => [Penalty::class, PenaltiesController::class, 'delete-penalties', 'phiếu phạt', false],
        'shifts'               => [Shift::class, ShiftsController::class, 'delete-shifts', 'ca làm việc', false],
        'holidays'             => [Holiday::class, HolidaysController::class, 'delete-holidays', 'ngày nghỉ lễ', false],
        'attendance-locations' => [AttendanceLocation::class, AttendanceLocationsController::class, 'delete-attendance-locations', 'điểm chấm công', false],
        'attendance-logs'      => [AttendanceLog::class, AttendanceLogsController::class, 'delete-attendance-logs', 'bản ghi chấm công', false],
        'regulations'          => [Regulation::class, RegulationsController::class, 'delete-regulations', 'quy chế', false],
        'reward-categories'    => [RewardCategory::class, RewardCategoriesController::class, 'delete-reward-categories', 'danh mục thưởng', false],
        'reward-types'         => [RewardType::class, RewardTypesController::class, 'delete-reward-types', 'loại thưởng', false],
        'rewards'              => [Reward::class, RewardsController::class, 'delete-rewards', 'phiếu thưởng', false],
        'users'                => [User::class, UsersController::class, 'manage-users', 'người dùng', false],
    ];

    /** Module nằm trong khu vực Nhân sự (cần access-hr, giống route destroy đơn lẻ) */
    public const HR_AREA_MODULES = ['employees', 'teams', 'branches', 'positions', 'shifts', 'holidays', 'attendance-locations', 'attendance-logs'];

    /** destroy() của các module này luôn chỉ vô hiệu hoá (không xoá hẳn) */
    public const DEACTIVATE_ONLY = ['violations', 'regulations', 'holidays', 'attendance-locations'];

    public static function verbFor(string $module, ?string $deleteType = null): string
    {
        if (in_array($module, self::DEACTIVATE_ONLY, true)) {
            return 'vô hiệu hoá';
        }
        if (!empty(self::MODULES[$module][4]) && $deleteType !== 'permanent') {
            return 'vô hiệu hoá';
        }

        return 'xoá';
    }

    public function __invoke(Request $request, string $module)
    {
        abort_unless(isset(self::MODULES[$module]), 404);
        [$modelClass, $controllerClass, $permission, $label] = self::MODULES[$module];

        // Cùng permission với route destroy đơn lẻ của module
        Gate::authorize($permission);

        // Các module thuộc khu vực Nhân sự: route destroy đơn lẻ đã chặn bằng access-hr, xoá hàng loạt phải chặn tương đương.
        if (in_array($module, self::HR_AREA_MODULES, true)) {
            abort_unless(auth()->user()?->can('access-hr'), 403);
        }

        $validated = $request->validate([
            'ids'          => ['required', 'array', 'min:1', 'max:' . self::MAX_ITEMS],
            'ids.*'        => ['integer', 'distinct'],
            '_delete_type' => ['nullable', 'in:permanent,deactivate'],
        ]);

        $controller = app($controllerClass);
        $paramName = $this->modelParameterName($controllerClass, $modelClass);
        $models = $modelClass::whereIn('id', $validated['ids'])->get()->keyBy('id');

        $ok = 0;
        $failures = [];

        foreach ($validated['ids'] as $id) {
            $model = $models->get($id);
            if (!$model) {
                $failures[] = "#$id: không tồn tại hoặc đã bị xoá";
                continue;
            }

            session()->forget(['error', 'success']);
            try {
                app()->call([$controller, 'destroy'], [$paramName => $model]);
                $error = session()->pull('error');
                if ($error) {
                    $failures[] = $this->displayName($model) . ': ' . $error;
                } else {
                    $ok++;
                }
            } catch (HttpExceptionInterface $e) {
                $failures[] = $this->displayName($model) . ': ' . ($e->getMessage() ?: 'Không được phép xoá');
            } catch (Throwable $e) {
                Log::error("Bulk delete $module #$id thất bại", ['exception' => $e]);
                $failures[] = $this->displayName($model) . ': lỗi hệ thống';
            }
        }

        session()->forget(['error', 'success']);

        $verb = self::verbFor($module, $request->input('_delete_type'));

        $response = redirect()->back();
        if ($ok > 0) {
            $response->with('success', "Đã $verb $ok $label.");
        }
        if ($failures) {
            $shown = array_slice($failures, 0, 5);
            $more = count($failures) - count($shown);
            $response->with('error', 'Không thể ' . $verb . ' ' . count($failures) . " $label: "
                . implode(' · ', $shown) . ($more > 0 ? " · và $more mục khác" : ''));
        }

        return $response;
    }

    /** Tên tham số kiểu Model trong destroy() (VD `$penalty`) để truyền đúng qua app()->call(). */
    private function modelParameterName(string $controllerClass, string $modelClass): string
    {
        foreach ((new ReflectionMethod($controllerClass, 'destroy'))->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && is_a($modelClass, $type->getName(), true)) {
                return $param->getName();
            }
        }

        throw new \LogicException("$controllerClass::destroy() không có tham số kiểu $modelClass");
    }

    private function displayName($model): string
    {
        return $model->code ?? $model->name ?? ('#' . $model->getKey());
    }
}
