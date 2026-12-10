<?php

namespace App\Support\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * MỘT nguồn cấu hình menu điều hướng (nhóm cha → mục con) dùng chung cho:
 *  - sidebar desktop + panel trượt (resources/views/components/sidebar.blade.php),
 *  - menu mobile dạng thư mục (resources/views/mobile/menu/index.blade.php, các nhóm HR),
 *  - dữ liệu ô tìm kiếm ở topbar (components/topbar.blade.php).
 *
 * Mỗi mục: label, route, icon (bootstrap-icons), perm (null = ai cũng thấy; chuỗi/mảng = có MỘT
 * trong các quyền là thấy), active (mẫu tên route, hỗ trợ `*`), và các cờ tuỳ chọn:
 *  requires_shift, setting (khoá => giá trị bắt buộc), newtab, badge, keywords, search_label, search(false = không đưa vào tìm kiếm).
 * Mục có route chưa tồn tại bị bỏ qua (Route::has). Nhóm không còn mục nào thì không hiện.
 */
class SidebarMenu
{
    /** @return array<int, array<string, mixed>> */
    public static function definition(): array
    {
        return [
            [
                'key' => 'overview', 'label' => 'Tổng quan', 'icon' => 'bi-grid', 'section' => 'general',
                'items' => [
                    self::item('Bảng điều khiển', 'dashboard', 'bi-speedometer2', null, ['dashboard*'], ['search_label' => 'Bảng điều khiển']),
                    self::item('Thông báo', 'notifications.index', 'bi-bell', null, ['notifications*'], ['badge' => 'notifications']),
                    self::item('Nội Quy Công Ty', 'policy.index', 'bi-file-earmark-text', null, ['policy*'], ['newtab' => true, 'search' => false]),
                ],
            ],
            [
                'key' => 'hr-overview', 'label' => 'Tổng quan HR', 'icon' => 'bi-speedometer2', 'section' => 'hr',
                'items' => [
                    self::item('Bảng điều hành nhân sự', 'hr-dashboard.index', 'bi-speedometer2', 'view-hr-dashboard', ['hr-dashboard.*'], ['keywords' => 'dashboard tổng quan nhân sự kpi lịch đi làm']),
                    self::item('Việc cần xử lý', 'hr-inbox.index', 'bi-inboxes', 'view-hr-inbox', ['hr-inbox.*'], ['keywords' => 'inbox cảnh báo hợp đồng hết hạn nhắc việc']),
                    self::item('Việc định kỳ', 'hr-recurring-tasks.index', 'bi-arrow-repeat', 'view-hr-inbox', ['hr-recurring-tasks.*'], ['keywords' => 'công việc định kỳ lặp lại hàng tháng nhắc việc']),
                ],
            ],
            [
                'key' => 'hr-profile', 'label' => 'Hồ sơ & Tổ chức', 'icon' => 'bi-people', 'section' => 'hr',
                'items' => [
                    self::item('Hồ sơ Nhân Sự', 'employees.index', 'bi-person-vcard', ['view-employees', 'view-hr-profiles'], ['employees*', 'hr-profiles*'], ['keywords' => 'nhân viên hồ sơ liên hệ khẩn cấp']),
                    self::item('Đội nhóm', 'teams.index', 'bi-diagram-3', 'view-teams', ['teams*']),
                    self::item('Chi nhánh', 'branches.index', 'bi-building', 'view-branches', ['branches*']),
                    self::item('Chức danh', 'positions.index', 'bi-person-badge', 'view-positions', ['positions*']),
                    self::item('Sơ đồ tổ chức', 'org-chart.index', 'bi-diagram-2', 'view-org-chart', ['org-chart.*'], ['keywords' => 'định biên phòng ban cơ cấu']),
                    self::item('Hồ sơ giấy tờ', 'hr-document-matrix.index', 'bi-ui-checks-grid', 'view-document-compliance', ['hr-document-matrix.*'], ['keywords' => 'giấy tờ hồ sơ thiếu hạn ma trận']),
                    self::item('Hợp đồng', 'hr-contracts.index', 'bi-file-earmark-text', 'view-employee-contracts', ['hr-contracts.*', 'contract-templates.*']),
                    self::item('Kho tài liệu', 'hr-documents.index', 'bi-folder2-open', 'view-documents', ['hr-documents.*'], ['keywords' => 'SOP nội quy xác nhận']),
                    self::item('Truyền thông nội bộ', 'hr-announcements.index', 'bi-megaphone', 'view-announcements', ['hr-announcements.*'], ['keywords' => 'thông báo công ty']),
                    self::item('Thiết bị, tài sản', 'assets.index', 'bi-pc-display', 'view-assets', ['assets.*'], ['keywords' => 'tài sản thiết bị laptop phần mềm bàn giao thu hồi khấu hao']),
                ],
            ],
            [
                'key' => 'shifts', 'label' => 'Ca làm việc', 'icon' => 'bi-calendar3', 'section' => 'hr',
                'items' => [
                    self::item('Lịch làm việc', 'my-schedule.index', 'bi-calendar3', 'view-own-schedule', ['my-schedule*'], ['keywords' => 'ca làm việc']),
                    self::item('Ca làm việc', 'shifts.index', 'bi-clock-history', 'view-shifts', ['shifts*'], ['keywords' => 'mẫu ca chấm công']),
                    self::item('Xếp ca', 'shift-schedules.index', 'bi-calendar-week', 'view-shift-schedules', ['shift-schedules*'], ['keywords' => 'xep ca lich cham cong']),
                    self::item('Lịch vận hành', 'operational-schedule.index', 'bi-calendar2-range', 'view-shift-coverage', ['operational-schedule*']),
                    self::item('Định biên ca', 'shift-coverage-requirements.index', 'bi-people-fill', 'view-shift-coverage', ['shift-coverage-requirements*']),
                    self::item('Ngày nghỉ lễ', 'holidays.index', 'bi-calendar-event', 'view-holidays', ['holidays*']),
                ],
            ],
            [
                'key' => 'attendance', 'label' => 'Chấm công & Nghỉ phép', 'icon' => 'bi-fingerprint', 'section' => 'hr',
                'items' => [
                    self::item('Chấm công', 'attendance.index', 'bi-fingerprint', 'checkin-attendance', ['attendance.*'], ['requires_shift' => true, 'keywords' => 'check in check out']),
                    self::item('Lịch sử chấm công', 'my-attendance-logs.index', 'bi-list-check', 'view-own-attendance', ['my-attendance-logs*'], ['requires_shift' => true, 'keywords' => 'chấm công']),
                    self::item('Điểm chấm công', 'attendance-locations.index', 'bi-geo-alt', 'view-attendance-locations', ['attendance-locations*'], ['keywords' => 'chấm công gps wifi']),
                    self::item('Báo cáo chấm công', 'attendance-logs.index', 'bi-clipboard-check', 'view-attendance', ['attendance-logs*'], ['keywords' => 'chấm công']),
                    self::item('Cảnh báo Ca', 'attendance-alerts.index', 'bi-exclamation-triangle', 'view-attendance-alerts', ['attendance-alerts*'], ['badge' => 'alerts']),
                    self::item('Xác nhận công', 'timesheet-confirmation.index', 'bi-check2-square', 'view-own-timesheet-confirmation', ['timesheet-confirmation.*'], ['requires_shift' => true, 'setting' => ['timesheet_confirmation_enabled' => '1']]),
                    self::item('Xác nhận công (HR)', 'timesheet-confirmations.index', 'bi-clipboard2-check-fill', 'view-timesheet-confirmations', ['timesheet-confirmations.*'], ['setting' => ['timesheet_confirmation_enabled' => '1']]),
                    self::item('Đơn & Phê duyệt', 'staff-requests.index', 'bi-clipboard2-check', ['view-staff-requests', 'view-leave-requests', 'view-shift-swaps'], ['staff-requests*', 'leave-requests*', 'shift-swap-requests*'], ['keywords' => 'nghỉ phép đổi ca tăng ca yêu cầu']),
                    self::item('Phép năm', 'annual-leave.index', 'bi-calendar2-check', 'view-annual-leave', ['annual-leave*']),
                ],
            ],
            [
                'key' => 'payroll', 'label' => 'Lương', 'icon' => 'bi-cash-coin', 'section' => 'hr',
                'items' => [
                    self::item('Thiết lập tính lương', 'payroll-settings.index', 'bi-calculator', 'view-payroll-settings', ['payroll-settings.*'], ['keywords' => 'lương phụ cấp tham số bảo hiểm thuế tncn khoản lương vùng lương tối thiểu']),
                    self::item('Cơ cấu nhân sự', 'payroll-staffing.index', 'bi-people-fill', 'view-payroll-staffing', ['payroll-staffing.*'], ['keywords' => 'cơ cấu nhân sự bảng lương dự kiến chi phí nhân sự tháng định biên lương']),
                    self::item('Bảng lương', 'payroll.index', 'bi-cash-coin', 'view-payroll', ['payroll.*'], ['keywords' => 'bảng lương chốt lương tính lương thực lĩnh thuế bảo hiểm']),
                    self::item('Phiếu lương', 'payslips.index', 'bi-receipt', 'send-payslips', ['payslips.*'], ['keywords' => 'phát phiếu lương email câu hỏi phiếu lương']),
                    self::item('Phiếu lương của tôi', 'my-payslips.index', 'bi-wallet2', 'view-own-payslip', ['my-payslips.*'], ['keywords' => 'lương của tôi thu nhập']),
                    self::item('Bảng chi lương', 'payouts.index', 'bi-bank', 'view-payouts', ['payouts.*'], ['keywords' => 'chi lương chuyển khoản tiền mặt ngân hàng trả lương lô chi']),
                ],
            ],
            [
                'key' => 'insurance', 'label' => 'Bảo hiểm xã hội', 'icon' => 'bi-shield-check', 'section' => 'hr',
                'items' => [
                    self::item('Danh sách đóng BHXH', 'insurance.index', 'bi-shield-check', 'view-insurance', ['insurance.index', 'insurance.export', 'insurance.changes.*'], ['search_label' => 'Bảo hiểm xã hội', 'keywords' => 'bhxh bảo hiểm xã hội c12 báo tăng báo giảm công đoàn bhyt bhtn']),
                    self::item('Mẫu C12', 'insurance.c12.index', 'bi-file-earmark-medical', 'view-insurance', ['insurance.c12.*'], ['keywords' => 'c12 bhxh đối chiếu']),
                    self::item('Thiết lập BHXH', 'insurance.settings.index', 'bi-sliders', 'view-insurance', ['insurance.settings.*'], ['keywords' => 'đơn vị mã bhxh thiết lập']),
                ],
            ],
            [
                'key' => 'recruitment', 'label' => 'Tuyển dụng', 'icon' => 'bi-briefcase', 'section' => 'hr',
                'items' => [
                    self::item('Nhu cầu tuyển dụng', 'job-requisitions.index', 'bi-briefcase', 'view-recruitment', ['job-requisitions.*'], ['keywords' => 'tuyển dụng yêu cầu tuyển người vị trí headcount']),
                    self::item('Ngân hàng ứng viên', 'candidates.index', 'bi-person-lines-fill', 'view-recruitment', ['candidates.*'], ['keywords' => 'ứng viên cv hồ sơ ứng tuyển talent pool']),
                    self::item('Lịch phỏng vấn', 'interviews.index', 'bi-calendar-event', 'view-recruitment', ['interviews.*'], ['keywords' => 'phỏng vấn lịch hẹn vòng phỏng vấn']),
                    self::item('Kết quả phỏng vấn', 'interview-results.index', 'bi-clipboard2-check', 'view-recruitment', ['interview-results.*'], ['keywords' => 'đánh giá phỏng vấn chấm điểm đạt không đạt offer']),
                    self::item('Cổng tuyển dụng', 'recruitment-portal.index', 'bi-globe2', 'manage-recruitment-portal', ['recruitment-portal.*'], ['keywords' => 'careers trang tuyển dụng đăng tin nộp hồ sơ chính sách dữ liệu']),
                ],
            ],
            [
                'key' => 'onboarding', 'label' => 'Hội nhập', 'icon' => 'bi-person-plus', 'section' => 'hr',
                'items' => [
                    self::item('Hội nhập nhân sự mới', 'onboarding.index', 'bi-person-plus', 'view-onboarding', ['onboarding.*'], ['keywords' => 'onboarding nhân viên mới hội nhập checklist đón người mới']),
                    self::item('Thiết lập hành trình', 'onboarding-templates.index', 'bi-collection', 'manage-onboarding-templates', ['onboarding-templates.*'], ['keywords' => 'mẫu hội nhập kho biểu mẫu checklist']),
                    self::item('Hành trình hội nhập của tôi', 'my-onboarding.index', 'bi-signpost-2', 'view-own-onboarding', ['my-onboarding.*'], ['keywords' => 'hội nhập việc được giao']),
                ],
            ],
            [
                'key' => 'learning', 'label' => 'Đào tạo', 'icon' => 'bi-mortarboard', 'section' => 'hr',
                'items' => [
                    self::item('Kho khóa học', 'courses.index', 'bi-mortarboard', 'view-courses', ['courses.*'], ['keywords' => 'đào tạo khóa học bài học elearning nội bộ']),
                    self::item('Theo dõi học tập', 'learning-tracking.index', 'bi-graph-up-arrow', 'view-learning-tracking', ['learning-tracking.*'], ['keywords' => 'tiến độ học tập hoàn thành quá hạn đào tạo']),
                    self::item('Chấm bài', 'quiz-grading.index', 'bi-pencil-square', 'grade-quizzes', ['quiz-grading.*'], ['keywords' => 'chấm bài kiểm tra tự luận quiz']),
                    self::item('Khóa học của tôi', 'my-learning.index', 'bi-journal-bookmark', 'view-own-learning', ['my-learning.*'], ['keywords' => 'học tập của tôi khóa học được giao']),
                ],
            ],
            [
                'key' => 'accounts', 'label' => 'Tài khoản & Phân quyền', 'icon' => 'bi-person-gear', 'section' => 'hr',
                'items' => [
                    self::item('Tài khoản nhân viên', 'staff-accounts.index', 'bi-person-lock', 'provision-staff-accounts', ['staff-accounts.*'], ['keywords' => 'cấp tài khoản mời đặt mật khẩu khóa mở khóa đăng nhập']),
                    self::item('Người duyệt đơn', 'team-approvers.index', 'bi-person-check', 'manage-team-approvers', ['team-approvers.*'], ['keywords' => 'duyệt đơn nghỉ phép theo đội nhóm phòng ban']),
                    self::item('Tài khoản', 'users.index', 'bi-people', 'manage-users', ['users*']),
                    self::item('Vai trò & Quyền hạn', 'roles.index', 'bi-shield-lock', 'manage-roles', ['roles*']),
                ],
            ],
            [
                'key' => 'discipline', 'label' => 'Thưởng phạt', 'icon' => 'bi-trophy', 'section' => 'general',
                'items' => [
                    self::item('Ngưỡng phạt tự động', 'attendance-import.rules.index', 'bi-sliders', 'import-attendance', ['attendance-import.rules.*']),
                    self::item('Xử phạt', 'penalties.index', 'bi-hammer', 'view-penalties', ['penalties*']),
                    self::item('Thưởng điểm', 'rewards.index', 'bi-gift', 'view-rewards', ['rewards*']),
                    self::item('Khiếu nại', 'appeals.index', 'bi-chat-left-text', 'view-appeals', ['appeals*']),
                    self::item('Báo cáo vi phạm', 'reports.index', 'bi-flag', 'view-reports', ['reports*']),
                    self::item('Bảng xếp hạng', 'rankings.index', 'bi-trophy', null, ['rankings*']),
                    self::item('Redzone', 'redzone.index', 'bi-exclamation-octagon', 'view-redzone', ['redzone*'], ['badge' => 'redzone']),
                    self::item('Đánh giá khách hàng', 'customer-reviews.index', 'bi-chat-left-text', 'view-customer-reviews', ['customer-reviews*'], ['keywords' => 'đánh giá khách review sao pss chưa quy lỗi']),
                ],
            ],
            [
                'key' => 'catalog', 'label' => 'Danh mục thưởng phạt', 'icon' => 'bi-collection', 'section' => 'general',
                'items' => [
                    self::item('Vi phạm', 'violations.index', 'bi-book', 'view-violations', ['violations*']),
                    self::item('Loại thưởng', 'reward-types.index', 'bi-star', 'view-reward-types', ['reward-types*']),
                    self::item('Danh sách quy chế', 'regulations.index', 'bi-journal-check', 'view-regulations', ['regulations*'], ['keywords' => 'quy chế quy định']),
                    self::item('Danh mục thưởng', 'reward-categories.index', 'bi-folder-check', 'view-reward-categories', ['reward-categories*']),
                ],
            ],
            [
                'key' => 'system', 'label' => 'Hệ thống', 'icon' => 'bi-gear', 'section' => 'system',
                'items' => [
                    self::item('Nhập / xuất dữ liệu', 'attendance-import.index', 'bi-arrow-down-up', ['import-attendance', 'view-attendance', 'view-shift-schedules', 'view-employee-contracts', 'view-assets', 'view-payroll', 'view-insurance', 'view-hr-inbox', 'manage-settings', 'view-documents', 'view-announcements', 'view-payroll-staffing', 'view-payouts'], ['attendance-import.index', 'attendance-import.upload', 'attendance-import.preview', 'attendance-import.confirm'], ['keywords' => 'import export nhập xuất excel csv chấm công']),
                    self::item('Cài đặt', 'settings.index', 'bi-gear', 'manage-settings', ['settings*']),
                    self::item('Cài đặt đánh giá khách', 'review-settings.index', 'bi-sliders', 'manage-review-settings', ['review-settings*'], ['keywords' => 'đánh giá khách ánh xạ lý do team trần điểm']),
                    self::item('Google Sheets', 'google-sheets.index', 'bi-file-earmark-spreadsheet', 'manage-settings', ['google-sheets*']),
                    self::item('Quản lý chủ đề', 'themes.index', 'bi-palette', 'manage-settings', ['themes*']),
                    self::item('Nhật ký hoạt động', 'activity.log', 'bi-clipboard-data', 'view-activity-log', ['activity*']),
                    self::item('System Logs', 'log-viewer.index', 'bi-terminal', 'view-log-viewer', ['log-viewer*'], ['path' => 'log-viewer']),
                ],
            ],
        ];
    }

    /**
     * Menu đã lọc theo quyền của $user: chỉ các nhóm còn ít nhất một mục, mỗi mục kèm url/active/badge.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(?User $user, ?string $routeName = null, ?string $path = null): array
    {
        if (! $user) {
            return [];
        }

        $routeName ??= request()->route()?->getName() ?? '';
        $path ??= request()->path();
        $counts = [];
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (! Route::has($item['route'])) {
                    continue;
                }
                if (! empty($item['requires_shift']) && ! $user->canSeeSelfAttendance()) {
                    continue;
                }
                if (! empty($item['setting']) && ! self::settingsMatch($item['setting'])) {
                    continue;
                }
                if ($item['perm'] !== null && ! $user->canAny((array) $item['perm'])) {
                    continue;
                }

                $active = collect($item['active'])->contains(fn ($pattern) => Str::is($pattern, $routeName))
                    || (isset($item['path']) && str_starts_with($path, $item['path']));

                $badge = null;
                if (! empty($item['badge'])) {
                    $counts[$item['badge']] ??= self::badgeCount($item['badge'], $user);
                    $badge = $counts[$item['badge']];
                }

                $items[] = [
                    'key' => $item['route'],
                    'label' => $item['label'],
                    'url' => route($item['route']),
                    'icon' => $item['icon'],
                    'active' => $active,
                    'newtab' => ! empty($item['newtab']),
                    'badge_type' => $item['badge'] ?? null,
                    'badge' => $badge,
                    'search' => $item['search'] ?? true,
                    'search_label' => $item['search_label'] ?? $item['label'],
                    'keywords' => $item['keywords'] ?? '',
                ];
            }

            if ($items === []) {
                continue;
            }

            $groups[] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'icon' => $group['icon'],
                'section' => $group['section'],
                'active' => collect($items)->contains('active', true),
                'items' => $items,
            ];
        }

        return $groups;
    }

    /**
     * Dữ liệu cho ô tìm kiếm topbar: cùng danh sách trang + cùng điều kiện quyền với sidebar.
     *
     * @return \Illuminate\Support\Collection<int, array{label:string,url:string,icon:string,keywords:string}>
     */
    public static function searchItems(?User $user)
    {
        $items = collect();
        foreach (self::forUser($user) as $group) {
            foreach ($group['items'] as $item) {
                if (! $item['search']) {
                    continue;
                }
                $items->push([
                    'label' => $item['search_label'],
                    'url' => $item['url'],
                    'icon' => $item['icon'],
                    'keywords' => trim($item['keywords'].' '.$group['label']),
                ]);
            }
        }

        if ($user && Route::has('profile.show')) {
            $items->push(['label' => 'Hồ sơ của tôi', 'url' => route('profile.show'), 'icon' => 'bi-person', 'keywords' => '']);
        }
        if ($user && Route::has('profile.settings') && $user->can('checkin-attendance')) {
            $items->push(['label' => 'Cài đặt cá nhân', 'url' => route('profile.settings'), 'icon' => 'bi-gear', 'keywords' => 'nhân vật streak chấm công']);
        }

        return $items->values();
    }

    /** @param array<string,string> $settings */
    private static function settingsMatch(array $settings): bool
    {
        foreach ($settings as $key => $expected) {
            if (\App\Models\Setting::getValue($key, '0') !== $expected) {
                return false;
            }
        }

        return true;
    }

    private static function badgeCount(string $type, User $user): int
    {
        try {
            return match ($type) {
                'notifications' => \App\Models\Notification::where('user_id', $user->id)->whereNull('read_at')->count(),
                'redzone' => $user->can('view-redzone') ? (int) app(\App\Services\RedzoneService::class)->redzoneCount() : 0,
                'alerts' => $user->can('view-attendance-alerts')
                    ? \App\Models\AttendanceAlert::forViewer($user)
                        ->whereHas('shiftSchedule.attendanceLog')
                        ->whereIn('status', ['open', 'seen'])
                        ->count()
                    : 0,
                default => 0,
            };
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param  string|array<int,string>|null  $perm
     * @param  array<int,string>  $active
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private static function item(string $label, string $route, string $icon, string|array|null $perm, array $active, array $extra = []): array
    {
        return array_merge([
            'label' => $label,
            'route' => $route,
            'icon' => $icon,
            'perm' => $perm,
            'active' => $active,
        ], $extra);
    }
}
