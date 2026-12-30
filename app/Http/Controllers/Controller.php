<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected function permissionGroups(): array
    {
        return [
            'Khu vực Nhân sự' => [
                'access-hr' => 'Vào khu vực Nhân sự (menu và URL quản trị Nhân sự, Lương, Bảo hiểm, Chấm công, Ca làm việc...)',
            ],
            'Hồ sơ Nhân Sự & phạm vi' => [
                'view-hr-profiles' => 'Xem hồ sơ HR trong phạm vi',
                'edit-hr-profiles' => 'Cập nhật hồ sơ HR',
                'view-sensitive-employee-data' => 'Xem dữ liệu nhân sự nhạy cảm',
                'manage-hr-all-branches' => 'Phạm vi HR và tài sản toàn hệ thống',
                'view-hr-team' => 'Phạm vi HR chi nhánh của tài khoản',
            ],
            'Hợp đồng nhân viên' => [
                'view-employee-contracts' => 'Xem và tải hợp đồng trong phạm vi',
                'manage-employee-contracts' => 'Quản lý hợp đồng trong phạm vi',
            ],
            'Thiết bị, tài sản' => [
                'manage-assets-all-branches' => 'Phạm vi tài sản toàn hệ thống (không có quyền này thì chỉ chi nhánh của tài khoản)',
                'view-assets' => 'Vào khu vực Tài sản và xem tài sản trong phạm vi',
                'create-assets' => 'Thêm và nhập tài sản',
                'edit-assets' => 'Sửa tài sản, nhóm, gia hạn',
                'delete-assets' => 'Xoá tài sản',
                'assign-assets' => 'Bàn giao và thu hồi tài sản',
                'export-assets' => 'Xuất Excel tài sản',
            ],
            'Thiết lập tính lương' => [
                'view-payroll-settings' => 'Xem thiết lập tính lương',
                'edit-payroll-settings' => 'Sửa khoản lương, tham số, cài đặt chi nhánh',
                'verify-payroll-parameters' => 'Xác nhận tham số theo luật',
            ],
            'Cơ cấu nhân sự (bảng lương dự kiến)' => [
                'view-payroll-staffing' => 'Xem cơ cấu nhân sự tháng',
                'edit-payroll-staffing' => 'Tạo, sửa, đồng bộ cơ cấu nhân sự',
                'approve-payroll-staffing' => 'Duyệt và mở lại cơ cấu nhân sự',
                'export-payroll' => 'Xuất Excel dữ liệu lương',
            ],
            'Bảng lương và phiếu lương' => [
                'view-payroll' => 'Xem bảng lương trong phạm vi',
                'calculate-payroll' => 'Tạo kỳ, tính lương, sửa tay, nhập Excel',
                'lock-payroll' => 'Chốt bảng lương',
                'approve-payroll' => 'Duyệt bảng lương',
                'reopen-payroll' => 'Mở lại bảng lương đã chốt',
                'send-payslips' => 'Phát phiếu lương, gửi email, trả lời câu hỏi',
                'view-own-payslip' => 'Xem phiếu lương của chính mình',
                'view-hr-payroll-summary' => 'Xem quỹ lương trên Bảng điều hành nhân sự',
            ],
            'Bảng chi lương' => [
                'view-payouts' => 'Xem bảng chi lương trong phạm vi (số tài khoản bị che nếu thiếu quyền dữ liệu nhạy cảm)',
                'create-payouts' => 'Lập, đánh dấu đã chi, huỷ bảng chi; ghi nhận đã nhận tiền mặt',
                'export-payouts' => 'Xuất file chuyển khoản ngân hàng (cần thêm quyền xem dữ liệu nhạy cảm)',
            ],
            'Bảo hiểm xã hội' => [
                'view-insurance' => 'Xem danh sách đóng BHXH, biến động cần báo, mẫu C12 trong phạm vi',
                'manage-insurance' => 'Đánh dấu đã báo tăng/giảm/điều chỉnh cho cơ quan BHXH',
                'edit-insurance-settings' => 'Sửa đơn vị tham gia BHXH và tham số bảo hiểm (nhóm insurance.*)',
                'export-insurance' => 'Xuất danh sách đóng BHXH ra Excel',
                'upload-c12' => 'Nhập số liệu và đính kèm file mẫu C12',
            ],
            'Tuyển dụng' => [
                'view-recruitment' => 'Xem nhu cầu tuyển dụng, ngân hàng ứng viên, lịch và kết quả phỏng vấn trong phạm vi',
                'create-job-requisitions' => 'Tạo nhu cầu tuyển dụng',
                'edit-job-requisitions' => 'Sửa, gửi duyệt, đóng nhu cầu tuyển dụng',
                'delete-job-requisitions' => 'Xoá nhu cầu tuyển dụng',
                'export-recruitment' => 'Xuất báo cáo tuyển dụng ra Excel',
                'manage-candidates' => 'Thêm, sửa, chuyển giai đoạn, nhập ứng viên',
                'delete-candidates' => 'Xoá ứng viên',
                'schedule-interviews' => 'Lên lịch phỏng vấn, mời người phỏng vấn',
                'record-interview-results' => 'Ghi nhận kết quả phỏng vấn',
                'evaluate-assigned-interviews' => 'Chấm điểm các buổi phỏng vấn được phân công cho mình',
                'send-offers' => 'Tạo và gửi thư mời nhận việc (offer)',
                'manage-recruitment-mail-templates' => 'Quản lý mẫu email tuyển dụng',
                'convert-candidates' => 'Chuyển ứng viên đã nhận việc thành nhân viên',
                'manage-recruitment-portal' => 'Quản lý cổng tuyển dụng công khai (trang việc làm, chính sách dữ liệu)',
            ],
            'Đào tạo nội bộ' => [
                'view-courses' => 'Xem kho khóa học',
                'manage-courses' => 'Tạo, sửa, xuất bản, xoá khóa học và bài học',
                'assign-courses' => 'Giao khóa học cho nhân viên, đội nhóm',
                'grade-quizzes' => 'Chấm bài kiểm tra tự luận',
                'view-learning-tracking' => 'Theo dõi tiến độ học tập trong phạm vi',
                'export-learning-tracking' => 'Xuất báo cáo học tập ra Excel',
                'view-own-learning' => 'Xem và học các khóa học của tôi',
            ],
            'Hội nhập nhân sự mới' => [
                'view-onboarding' => 'Xem hội nhập trong phạm vi',
                'manage-onboarding-templates' => 'Thiết lập hành trình (mẫu)',
                'start-onboarding' => 'Bắt đầu, đổi người phụ trách, huỷ hội nhập',
                'complete-onboarding-tasks' => 'Đánh dấu xong việc được giao',
                'view-own-onboarding' => 'Xem hành trình của tôi',
            ],
            'Tài khoản nhân viên & người duyệt đơn' => [
                'provision-staff-accounts' => 'Cấp, khóa, mở khóa tài khoản nhân viên',
                'manage-team-approvers' => 'Cấu hình người duyệt đơn theo đội nhóm',
                'approve-team-requests' => 'Duyệt đơn nghỉ phép, yêu cầu của đội mình được giao',
            ],
            'Kho tài liệu' => [
                'view-documents' => 'Đọc tài liệu được cấp quyền',
                'manage-documents' => 'Quản lý nhóm và bản nháp',
                'publish-documents' => 'Phát hành tài liệu',
                'acknowledge-documents' => 'Xác nhận tài liệu được giao',
                'export-document-receipts' => 'Xuất báo cáo xác nhận tài liệu',
            ],
            'Truyền thông nội bộ' => [
                'view-announcements' => 'Đọc thông báo được cấp quyền',
                'manage-announcements' => 'Soạn thông báo',
                'send-announcements' => 'Gửi, lên lịch và thu hồi',
                'acknowledge-announcements' => 'Xác nhận thông báo được giao',
                'export-announcement-receipts' => 'Xuất báo cáo người nhận',
            ],
            'Nhân viên' => [
                'view-employees'   => 'Xem danh sách',
                'create-employees' => 'Thêm mới',
                'edit-employees'   => 'Chỉnh sửa',
                'delete-employees' => 'Xóa',
            ],
            'Hồ sơ giấy tờ' => [
                'view-document-compliance' => 'Xem ma trận giấy tờ hồ sơ',
                'manage-document-types' => 'Quản lý danh mục loại giấy tờ',
            ],
            'Bảng điều hành nhân sự' => [
                'view-hr-dashboard' => 'Xem bảng điều hành nhân sự',
            ],
            'Việc cần xử lý' => [
                'view-hr-inbox' => 'Xem trung tâm việc cần xử lý',
                'resolve-hr-inbox' => 'Đánh dấu đã xử lý',
                'export-hr-inbox' => 'Xuất Excel việc cần xử lý',
                'manage-hr-alert-settings' => 'Cấu hình loại cảnh báo và ngưỡng',
                'manage-hr-recurring-tasks' => 'Quản lý việc định kỳ',
            ],
            'Sơ đồ tổ chức' => [
                'view-org-chart' => 'Xem sơ đồ tổ chức và định biên',
                'edit-headcount' => 'Chỉnh định biên của phòng ban',
            ],
            'Đội nhóm' => [
                'view-teams'   => 'Xem danh sách',
                'create-teams' => 'Thêm mới',
                'edit-teams'   => 'Chỉnh sửa',
                'delete-teams' => 'Xóa',
            ],
            'Chi nhánh' => [
                'view-branches'   => 'Xem danh sách',
                'create-branches' => 'Thêm mới',
                'edit-branches'   => 'Chỉnh sửa',
                'delete-branches' => 'Xóa',
            ],
            'Chức danh' => [
                'view-positions' => 'Xem chức danh',
                'create-positions' => 'Thêm chức danh',
                'edit-positions' => 'Sửa chức danh',
                'delete-positions' => 'Xóa chức danh',
            ],
            'Vi phạm' => [
                'view-violations'   => 'Xem danh sách',
                'create-violations' => 'Thêm mới',
                'edit-violations'   => 'Chỉnh sửa',
                'delete-violations' => 'Xóa',
            ],
            'Xử phạt' => [
                'view-penalties'    => 'Xem phiếu phạt',
                'create-penalties'  => 'Tạo phiếu phạt',
                'approve-penalties' => 'Duyệt phiếu phạt',
                'revoke-penalties'  => 'Thu hồi phiếu phạt',
                'delete-penalties'  => 'Xóa phiếu phạt',
                'delete-processed-penalties' => 'Xóa phiếu phạt đã xử lý',
            ],
            'Khen thưởng' => [
                'view-rewards'           => 'Xem phiếu thưởng',
                'create-rewards'         => 'Tạo phiếu thưởng',
                'delete-rewards'         => 'Xóa phiếu thưởng',
                'approve-rewards'        => 'Duyệt phiếu thưởng',
                'revoke-rewards'         => 'Thu hồi phiếu thưởng',
                'view-reward-types'      => 'Xem loại thưởng',
                'create-reward-types'    => 'Thêm loại thưởng',
                'edit-reward-types'      => 'Sửa loại thưởng',
                'delete-reward-types'    => 'Xóa loại thưởng',
                'view-reward-categories' => 'Xem danh mục thưởng',
                'create-reward-categories' => 'Thêm danh mục thưởng',
                'edit-reward-categories'   => 'Sửa danh mục thưởng',
                'delete-reward-categories' => 'Xóa danh mục thưởng',
            ],
            'Đánh giá khách' => [
                'view-customer-reviews'            => 'Xem đánh giá khách (chi nhánh của mình)',
                'view-all-branch-customer-reviews' => 'Xem đánh giá khách mọi chi nhánh',
                'manage-customer-reviews'          => 'Huỷ và gán nhân viên cho đánh giá',
                'manage-review-settings'           => 'Cài đặt đánh giá khách và ánh xạ lý do',
            ],
            'Báo cáo chéo' => [
                'view-reports'    => 'Xem báo cáo',
                'create-reports'  => 'Tạo báo cáo',
                'approve-reports' => 'Duyệt báo cáo',
            ],
            'Quy chế' => [
                'view-regulations'   => 'Xem danh sách',
                'create-regulations' => 'Thêm mới',
                'edit-regulations'   => 'Chỉnh sửa',
                'delete-regulations' => 'Xóa',
            ],
            'Khiếu nại' => [
                'create-appeals' => 'Tạo khiếu nại',
                'view-appeals'   => 'Xem khiếu nại',
                'review-appeals' => 'Xử lý khiếu nại',
            ],
            'Ca làm việc' => [
                'view-shifts'   => 'Xem mẫu ca',
                'create-shifts' => 'Thêm mẫu ca',
                'edit-shifts'   => 'Chỉnh sửa',
                'delete-shifts' => 'Xóa',
            ],
            'Xếp ca' => [
                'view-shift-schedules'   => 'Xem lịch xếp ca',
                'create-shift-schedules' => 'Xếp ca',
                'edit-shift-schedules'   => 'Chỉnh sửa lịch',
                'delete-shift-schedules' => 'Xóa lịch',
                'view-own-schedule'      => 'Xem lịch của bản thân',
            ],
            'Định biên ca' => [
                'view-shift-coverage' => 'Xem lịch vận hành & định biên',
                'manage-shift-coverage' => 'Cấu hình định biên ca',
            ],
            'Điểm chấm công' => [
                'view-attendance-locations'   => 'Xem điểm chấm công',
                'create-attendance-locations' => 'Thêm điểm chấm công',
                'edit-attendance-locations'   => 'Chỉnh sửa',
                'delete-attendance-locations' => 'Xóa',
            ],
            'Chấm công' => [
                'view-attendance'      => 'Xem báo cáo chấm công',
                'checkin-attendance'   => 'Tự chấm công',
                'view-own-attendance'  => 'Xem lịch sử chấm công của bản thân',
                'import-attendance'    => 'Nhập chấm công (import)',
                'create-attendance-logs' => 'Chấm công hộ',
                'edit-attendance-logs'   => 'Sửa lượt chấm công',
                'delete-attendance-logs' => 'Xóa lượt chấm công',
            ],
            'Cảnh báo ca' => [
                'view-attendance-alerts' => 'Xem cảnh báo ca',
                'manage-attendance-alerts' => 'Xử lý / miễn cảnh báo ca',
            ],
            'Xác nhận công' => [
                'view-own-timesheet-confirmation' => 'Tự xem/xác nhận công của bản thân',
                'view-timesheet-confirmations'    => 'Xem xác nhận công của nhân viên khác',
                'confirm-timesheet-on-behalf'     => 'Xác nhận công hộ',
            ],
            'Nghỉ phép & Đổi ca' => [
                'view-leave-requests'    => 'Xem đơn nghỉ phép',
                'create-leave-requests'  => 'Tạo đơn nghỉ phép',
                'approve-leave-requests' => 'Duyệt đơn nghỉ phép',
                'delete-leave-requests'  => 'Xóa đơn nghỉ phép',
                'view-shift-swaps'       => 'Xem đơn đổi ca',
                'create-shift-swaps'     => 'Tạo đơn đổi ca',
                'approve-shift-swaps'    => 'Duyệt đơn đổi ca',
                'delete-shift-swaps'     => 'Xóa đơn đổi ca',
            ],
            'Yêu cầu khác' => [
                'view-staff-requests'    => 'Xem yêu cầu',
                'create-staff-requests'  => 'Tạo yêu cầu',
                'edit-staff-requests'    => 'Sửa yêu cầu',
                'approve-staff-requests' => 'Duyệt yêu cầu',
                'delete-staff-requests'  => 'Xóa yêu cầu',
            ],
            'Phép năm' => [
                'view-annual-leave' => 'Xem báo cáo phép năm',
            ],
            'Vùng điểm' => [
                'view-redzone' => 'Xem vùng điểm & Redzone',
            ],
            'Ngày nghỉ lễ' => [
                'view-holidays'   => 'Xem danh sách',
                'create-holidays' => 'Thêm mới',
                'edit-holidays'   => 'Chỉnh sửa',
                'delete-holidays' => 'Xóa',
            ],
            'Xuất báo cáo Excel' => [
                'export-shift-schedules' => 'Xuất lịch xếp ca',
                'export-attendance'      => 'Xuất báo cáo chấm công',
                'export-own-schedule'    => 'Xuất lịch cá nhân',
            ],
            'Hệ thống' => [
                'view-activity-log'  => 'Xem nhật ký hoạt động',
                'manage-settings'    => 'Cài đặt hệ thống',
                'manage-users'       => 'Quản lý người dùng',
                'manage-roles'       => 'Quản lý vai trò & quyền hạn',
                'view-notifications' => 'Xem thông báo',
                'create-notifications' => 'Tạo thông báo',
                'view-log-viewer'    => 'Xem log hệ thống',
                'impersonate-users'  => 'Đăng nhập giả danh (impersonate)',
            ],
        ];
    }
}
