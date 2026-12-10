<?php

namespace Tests\Unit;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeDocumentType;
use App\Models\EmployeeDocumentWaiver;
use App\Models\EmployeeFile;
use App\Services\Hr\DocumentComplianceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentComplianceServiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        EmployeeDocumentType::query()->forceDelete();
        $this->branch = Branch::create(['name' => 'B1', 'code' => 'DCB1', 'is_active' => true]);
    }

    private function employee(array $attrs = []): Employee
    {
        $this->seq++;

        return Employee::create($attrs + ['branch_id' => $this->branch->id, 'code' => 'DC'.$this->seq, 'name' => 'Emp '.$this->seq, 'is_active' => true]);
    }

    private function type(string $code, array $attrs = []): EmployeeDocumentType
    {
        return EmployeeDocumentType::create($attrs + ['code' => $code, 'name' => $code, 'is_required' => true, 'sort_order' => 1]);
    }

    private function file(Employee $e, EmployeeDocumentType $t, ?string $expires = null): EmployeeFile
    {
        return EmployeeFile::create(['employee_id' => $e->id, 'document_type_id' => $t->id, 'label' => 'f', 'file_name' => 'f.pdf', 'file_path' => 'x/f.pdf', 'expires_on' => $expires]);
    }

    public function test_statuses_ok_expired_missing_not_applicable_waived(): void
    {
        $e = $this->employee();
        $ok = $this->type('OK');
        $expired = $this->type('EXP', ['has_expiry' => true]);
        $missing = $this->type('MISS');
        $na = $this->type('NA', ['applies_to' => ['employment_types' => ['intern'], 'is_office' => null, 'position_ids' => []]]);
        $waived = $this->type('WV');
        $this->file($e, $ok);
        $this->file($e, $expired, now()->subDay()->toDateString());
        EmployeeDocumentWaiver::create(['employee_id' => $e->id, 'document_type_id' => $waived->id, 'reason' => 'x']);

        $row = app(DocumentComplianceService::class)->matrix(collect([$e]))[$e->id];

        $this->assertSame('ok', $row['cells'][$ok->id]);
        $this->assertSame('expired', $row['cells'][$expired->id]);
        $this->assertSame('missing', $row['cells'][$missing->id]);
        $this->assertSame('not_applicable', $row['cells'][$na->id]);
        $this->assertSame('waived', $row['cells'][$waived->id]);
        $this->assertSame(3, $row['applicable']);
        $this->assertSame(1, $row['ok']);
        $this->assertSame(33, $row['percent']);
        $this->assertEqualsCanonicalizing(['EXP', 'MISS'], $row['missing_names']);
    }

    public function test_file_expiring_today_is_ok_and_valid_file_beats_expired_one(): void
    {
        $e = $this->employee();
        $t = $this->type('T', ['has_expiry' => true]);
        $this->file($e, $t, now()->subMonth()->toDateString());
        $this->file($e, $t, today()->toDateString());

        $this->assertSame('ok', app(DocumentComplianceService::class)->matrix(collect([$e]))[$e->id]['cells'][$t->id]);
    }

    public function test_percent_counts_only_required_types(): void
    {
        $e = $this->employee();
        $req = $this->type('REQ');
        $opt = $this->type('OPT', ['is_required' => false]);
        $this->file($e, $req);

        $row = app(DocumentComplianceService::class)->matrix(collect([$e]))[$e->id];

        $this->assertSame(1, $row['applicable']);
        $this->assertSame(100, $row['percent']);
        $this->assertSame('missing', $row['cells'][$opt->id]);
    }

    public function test_applies_to_rules_and_branch_scope(): void
    {
        $other = Branch::create(['name' => 'B2', 'code' => 'DCB2', 'is_active' => true]);
        $office = $this->employee(['is_office' => true, 'employment_type' => 'full_time']);
        $part = $this->employee(['is_office' => false, 'employment_type' => 'part_time']);
        $t1 = $this->type('OFFICE', ['applies_to' => ['employment_types' => [], 'is_office' => true, 'position_ids' => []]]);
        $t2 = $this->type('PT', ['applies_to' => ['employment_types' => ['part_time'], 'is_office' => null, 'position_ids' => []]]);
        $t3 = $this->type('BR', ['branch_id' => $other->id]);

        $m = app(DocumentComplianceService::class)->matrix(collect([$office, $part]));

        $this->assertSame('missing', $m[$office->id]['cells'][$t1->id]);
        $this->assertSame('not_applicable', $m[$part->id]['cells'][$t1->id]);
        $this->assertSame('not_applicable', $m[$office->id]['cells'][$t2->id]);
        $this->assertSame('missing', $m[$part->id]['cells'][$t2->id]);
        $this->assertSame('not_applicable', $m[$office->id]['cells'][$t3->id]);
    }

    public function test_no_applicable_required_types_counts_as_complete(): void
    {
        $e = $this->employee();
        $this->type('OPT', ['is_required' => false]);

        $this->assertSame(100, app(DocumentComplianceService::class)->matrix(collect([$e]))[$e->id]['percent']);
    }

    public function test_summary_counts_complete_and_total(): void
    {
        $a = $this->employee();
        $this->employee();
        $t = $this->type('T');
        $this->file($a, $t);

        $summary = app(DocumentComplianceService::class)->summary(Employee::query());

        $this->assertSame(['complete' => 1, 'total' => 2], $summary);
    }

    public function test_for_employee_returns_rows_with_files_and_percent(): void
    {
        $e = $this->employee();
        $t = $this->type('T');
        $this->type('U', ['sort_order' => 2]);
        $this->file($e, $t);

        $r = app(DocumentComplianceService::class)->forEmployee($e);

        $this->assertSame(50, $r['percent']);
        $this->assertSame('ok', $r['rows'][0]['status']);
        $this->assertCount(1, $r['rows'][0]['files']);
    }

    public function test_query_count_does_not_grow_with_employee_count(): void
    {
        $this->type('A');
        $this->type('B');
        $service = app(DocumentComplianceService::class);
        $few = collect(range(1, 3))->map(fn () => $this->employee());
        $many = $few->concat(collect(range(1, 27))->map(fn () => $this->employee()));

        $count = function ($employees) use ($service) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $service->matrix($employees);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $small = $count($few);
        $large = $count($many);

        $this->assertLessThanOrEqual($small + 2, $large);
        $this->assertLessThanOrEqual(3, $large);
    }
}
