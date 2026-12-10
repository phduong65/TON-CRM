<?php

namespace Tests\Unit;

use App\Exports\PayrollPeriodExport;
use App\Models\EmployeeContract;
use App\Models\PayrollLine;
use Tests\TestCase;

class EmployeeContractTypesTest extends TestCase
{
    public function test_new_part_time_types_exist_with_labels(): void
    {
        $this->assertSame('HĐLĐ bán thời gian xác định thời hạn 12 tháng', EmployeeContract::TYPES['part_time_fixed_12']);
        $this->assertSame('HĐLĐ bán thời gian không xác định thời hạn', EmployeeContract::TYPES['part_time_indefinite']);
        $this->assertSame('HĐLĐ bán thời gian', EmployeeContract::TYPES['part_time']);
        $this->assertSame(['part_time_fixed_12', 'part_time_indefinite', 'part_time'], EmployeeContract::PART_TIME_TYPES);
        $this->assertSame(['part_time'], EmployeeContract::LEGACY_TYPES);
        $this->assertSame([], array_diff(EmployeeContract::PART_TIME_TYPES, array_keys(EmployeeContract::TYPES)));
    }

    public function test_is_part_time(): void
    {
        foreach (EmployeeContract::PART_TIME_TYPES as $type) {
            $this->assertTrue(EmployeeContract::isPartTime($type), $type);
        }
        $this->assertFalse(EmployeeContract::isPartTime('fixed_12'));
        $this->assertFalse(EmployeeContract::isPartTime('collaborator'));
        $this->assertFalse(EmployeeContract::isPartTime(null));
    }

    public function test_payroll_export_shows_new_part_time_label(): void
    {
        $line = new PayrollLine(['contract_type' => 'part_time_fixed_12', 'employee_code' => 'NV1', 'employee_name' => 'A']);
        $line->setRelation('items', collect());

        $this->assertSame('HĐLĐ bán thời gian xác định thời hạn 12 tháng', PayrollPeriodExport::rows(collect([$line]), [])->first()[5]);
    }
}
