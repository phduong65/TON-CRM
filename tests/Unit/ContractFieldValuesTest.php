<?php

namespace Tests\Unit;

use App\Models\Branch;
use App\Models\ContractCompanySetting;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeProfile;
use App\Services\Hr\ContractFieldCatalog;
use App\Services\Hr\ContractFieldValues;
use Tests\TestCase;

class ContractFieldValuesTest extends TestCase
{
    private function employee(): Employee
    {
        $employee = new Employee(['name' => 'Ngô Văn Hiếu', 'code' => 'DS009', 'phone' => '0900000109', 'email' => 'hieu@example.test']);
        $employee->setRelation('branch', new Branch(['name' => 'Chi nhánh A']));
        $employee->setRelation('hrProfile', new EmployeeProfile([
            'gender' => 'male', 'date_of_birth' => '1999-08-28', 'identity_number' => '001099000009',
            'identity_issued_on' => '2021-03-14', 'address' => 'Thôn Trung, Hà Nội', 'education_level' => 'Cao đẳng',
            'bank_name' => 'Agribank', 'bank_account' => '1234567890',
        ]));

        return $employee;
    }

    private function company(): ContractCompanySetting
    {
        return new ContractCompanySetting(['company_name' => 'Đốm Sáng Edu', 'address' => '1 Phố A', 'tax_number' => '0101',
            'phone' => '024111', 'representative' => 'Trần Quang Minh', 'representative_title' => 'Giám đốc',
            'work_location' => 'Trụ sở công ty', 'pay_day' => 10, 'working_hours' => 'Thứ Hai – Thứ Sáu, 08:00–17:00']);
    }

    private function contract(array $overrides = []): EmployeeContract
    {
        return new EmployeeContract($overrides + [
            'number' => '02/2026/HĐLĐ-DS', 'type' => 'fixed_12', 'drafted_on' => '2026-12-07', 'signed_on' => '2026-12-07',
            'starts_on' => '2026-10-15', 'ends_on' => '2027-10-14', 'position_title' => 'Nhân viên truyền thông',
            'department' => 'Phòng Truyền thông', 'base_salary' => 5310000, 'performance_salary' => 0,
            'allowances' => [
                ['name' => 'Phụ cấp chức vụ', 'code' => 'position', 'amount' => 300000, 'unit' => 'monthly', 'insured' => true],
                ['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false],
                ['name' => 'Điện thoại', 'amount' => 200000, 'unit' => 'monthly', 'insured' => false],
            ],
        ]);
    }

    public function test_returns_every_catalog_key(): void
    {
        $values = (new ContractFieldValues)->for($this->contract(), $this->employee(), $this->company());
        $this->assertSame(array_keys(ContractFieldCatalog::all()), array_keys($values));
    }

    public function test_company_and_employee_values(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(), $this->employee(), $this->company());
        $this->assertSame('Đốm Sáng Edu', $v['ten_cong_ty']);
        $this->assertSame('024111', $v['dien_thoai']);
        $this->assertSame('10', $v['ngay_tra_luong']);
        $this->assertSame('Trụ sở công ty', $v['dia_diem_lam_viec']);
        $this->assertSame('Ngô Văn Hiếu', $v['ho_ten']);
        $this->assertSame('Nam', $v['gioi_tinh']);
        $this->assertSame('28/08/1999', $v['ngay_sinh']);
        $this->assertSame('001099000009', $v['so_cccd']);
        $this->assertSame('14/03/2021', $v['ngay_cap_cccd']);
        $this->assertSame('Agribank', $v['ngan_hang']);
        $this->assertSame('1234567890', $v['so_tai_khoan']);
        $this->assertSame('0900000109', $v['dien_thoai_nv']);
    }

    public function test_company_name_falls_back_to_branch_name(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(), $this->employee(), null);
        $this->assertSame('Chi nhánh A', $v['ten_cong_ty']);
        $this->assertNull($v['ma_so_thue']);
    }

    public function test_contract_money_dates_and_allowances(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(), $this->employee(), $this->company());
        $this->assertSame('HĐLĐ xác định thời hạn 12 tháng', $v['loai_hop_dong']);
        $this->assertSame('ngày 07 tháng 12 năm 2026', $v['ngay_ky_chu']);
        $this->assertSame('15/10/2026', $v['ngay_hieu_luc']);
        $this->assertSame('từ 15/10/2026 đến 14/10/2027', $v['thoi_han']);
        $this->assertSame('5.310.000', $v['muc_luong']);
        $this->assertSame('0', $v['luong_hieu_suat']);
        $this->assertNull($v['luong_hieu_suat_neu_co']);
        $this->assertSame('5.810.000', $v['tong_thu_nhap']);
        $this->assertSame('5.810.000', $v['tong_thu_nhap_neu_co']);
        $this->assertSame('5.610.000', $v['luong_dong_bhxh']);
        $this->assertSame('300.000', $v['phu_cap_chuc_vu']);
        $this->assertSame('Ăn ca: 30.000 đồng/ngày làm việc; Điện thoại: 200.000 đồng/tháng', $v['phu_cap_khac']);
        $this->assertStringContainsString("Phụ cấp chức vụ: 300.000 đồng/tháng · chọn đóng BHXH\nĂn ca: 30.000 đồng/ngày làm việc", $v['phu_cap']);
        $this->assertSame('Thứ Hai – Thứ Sáu, 08:00–17:00', $v['thoi_gian_lam_viec']);
    }

    public function test_base_salary_only_leaves_conditional_total_empty(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(['allowances' => [], 'performance_salary' => 0]), $this->employee(), $this->company());
        $this->assertNull($v['tong_thu_nhap_neu_co']);
        $this->assertNull($v['phu_cap_chuc_vu']);
        $this->assertNull($v['phu_cap_khac']);
    }

    public function test_indefinite_contract_term(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(['type' => 'indefinite', 'ends_on' => null]), $this->employee(), $this->company());
        $this->assertSame('không xác định thời hạn', $v['thoi_han']);
        $this->assertSame('Không thời hạn', $v['ngay_het_han']);
        $this->assertNull($v['ngay_het_han_chu']);
    }

    public function test_probation_days_are_computed_and_overridable(): void
    {
        $probation = $this->contract(['type' => 'probation', 'starts_on' => '2026-10-15', 'ends_on' => '2026-12-13']);
        $this->assertSame('60', (new ContractFieldValues)->for($probation, $this->employee(), $this->company())['so_ngay_thu_viec']);
        $override = $this->contract(['type' => 'probation', 'starts_on' => '2026-10-15', 'ends_on' => '2026-12-13', 'probation_days' => 30]);
        $this->assertSame('30', (new ContractFieldValues)->for($override, $this->employee(), $this->company())['so_ngay_thu_viec']);
        $this->assertNull((new ContractFieldValues)->for($this->contract(), $this->employee(), $this->company())['so_ngay_thu_viec']);
    }

    public function test_contract_working_hours_override_company_default(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(['working_hours' => 'Ca tối 18:00–23:00']), $this->employee(), $this->company());
        $this->assertSame('Ca tối 18:00–23:00', $v['thoi_gian_lam_viec']);
    }

    public function test_without_contract_all_contract_group_fields_are_null(): void
    {
        $v = (new ContractFieldValues)->for(null, $this->employee(), $this->company());
        foreach (ContractFieldCatalog::all() as $key => $def) {
            if ($def['group'] === ContractFieldCatalog::CONTRACT) {
                $this->assertNull($v[$key], $key);
            }
        }
        $this->assertSame('Ngô Văn Hiếu', $v['ho_ten']);
    }

    public function test_without_employee_and_company_everything_is_null(): void
    {
        $v = (new ContractFieldValues)->for(null, null, null);
        $this->assertSame(array_keys(ContractFieldCatalog::all()), array_keys($v));
        $this->assertNull($v['ho_ten']);
        $this->assertNull($v['ten_cong_ty']);
    }

    public function test_does_not_lazy_load_relations(): void
    {
        $loaded = $this->employee();
        $contract = $this->contract();
        $company = $this->company();
        $bare = new Employee(['name' => 'A']);
        $bare->id = 99;

        $queries = [];
        \DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        (new ContractFieldValues)->for($contract, $loaded, $company);
        $this->assertSame([], $queries, 'loaded relations');

        $v = (new ContractFieldValues)->for($contract, $bare, null);
        $this->assertSame([], $queries, 'unloaded relations');
        $this->assertNull($v['so_cccd']);
        $this->assertNull($v['ten_cong_ty']);
        $this->assertSame('A', $v['ho_ten']);
    }

    public function test_allowance_missing_keys_do_not_throw(): void
    {
        $v = (new ContractFieldValues)->for($this->contract(['allowances' => [['insured' => true], ['name' => 'X'], ['amount' => 5]]]), $this->employee(), $this->company());
        $this->assertIsString($v['phu_cap']);
        $this->assertSame('X: 0 đồng/tháng', explode("\n", $v['phu_cap'])[1]);
        $this->assertSame(': 5 đồng/tháng', $v['phu_cap_khac']);
    }
}
