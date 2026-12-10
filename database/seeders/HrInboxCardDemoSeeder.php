<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\LeaveRequest;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Dữ liệu giả lập cho thẻ HR inbox; chỉ chạy thủ công trên môi trường local. */
class HrInboxCardDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Dữ liệu mẫu chỉ được tạo trong môi trường local hoặc testing.');
        }

        DB::transaction(function (): void {
            $branch = Branch::firstOrCreate(['code' => 'INBOX-DEMO'], ['name' => 'Chi nhánh mẫu HR Inbox', 'is_active' => true]);
            $teams = [];
            foreach (['TT' => 'Truyền thông', 'TS' => 'Tuyển sinh', 'DT' => 'Đào tạo'] as $code => $name) {
                $teams[$code] = Team::firstOrCreate(['code' => 'INBOX-DEMO-'.$code], [
                    'name' => $name, 'branch_id' => $branch->id, 'is_active' => true, 'is_office' => true,
                ]);
            }
            $people = [
                ['01', 'Ngô Văn Hiếu (mẫu)', 'TT'], ['02', 'Vũ Thị Mai Phương (mẫu)', 'TS'],
                ['03', 'Đặng Minh Khoa (mẫu)', 'DT'], ['04', 'Hoàng Văn Đức (mẫu)', 'TS'],
            ];
            $employees = [];
            foreach ($people as [$code, $name, $team]) {
                $employees[$code] = Employee::firstOrCreate(['code' => 'INBOX-DEMO-'.$code], [
                    'name' => $name, 'branch_id' => $branch->id, 'team_id' => $teams[$team]->id,
                    'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true,
                    'joined_at' => today()->subYears(2),
                ]);
            }
            foreach ([['01', -49], ['03', 1], ['04', 7]] as [$code, $offset]) {
                EmployeeContract::firstOrCreate(['number' => 'INBOX-DEMO-HD-'.$code], [
                    'employee_id' => $employees[$code]->id, 'type' => 'fixed_12',
                    'starts_on' => today()->subYear(), 'ends_on' => today()->addDays($offset),
                ]);
            }
            LeaveRequest::firstOrCreate(['code' => 'INBOX-DEMO-NP-01'], [
                'employee_id' => $employees['02']->id, 'date_from' => today()->subDays(27),
                'date_to' => today()->subDays(26), 'type' => 'annual', 'reason' => 'Việc gia đình (dữ liệu mẫu)', 'status' => 'pending',
            ]);
            $category = AssetCategory::firstOrCreate(['name' => 'Phần mềm (mẫu HR Inbox)', 'type' => 'digital'], ['is_active' => true]);
            foreach ([['01', 'Google Workspace (mẫu)', -17], ['02', 'Zoom Pro (mẫu)', -5]] as [$code, $name, $offset]) {
                Asset::firstOrCreate(['code' => 'INBOX-DEMO-SW-'.$code], [
                    'name' => $name, 'asset_category_id' => $category->id, 'type' => 'digital',
                    'branch_id' => $branch->id, 'status' => 'stock', 'renewal_date' => today()->addDays($offset),
                ]);
            }
        });
    }
}
