<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollPeriod;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PayrollImportTest extends PayrollTestCase
{
    /** @param array<int, array<int, string>> $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $sheet = new Spreadsheet;
        $ws = $sheet->getActiveSheet();
        $all = array_merge([['employee_code', 'kpi_pct', 'bonus', 'advance', 'compensation']], $rows);
        foreach ($all as $r => $row) {
            foreach ($row as $c => $value) {
                $ws->setCellValueExplicit([$c + 1, $r + 1], (string) $value, DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'pay').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return new UploadedFile($path, 'nhap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function preview(PayrollPeriod $period, UploadedFile $file)
    {
        return $this->actingAs($this->hr)->post(route('payroll.import', $period), ['file' => $file]);
    }

    public function test_template_download_lists_employee_codes(): void
    {
        $period = $this->calculatedPeriod();

        $this->actingAs($this->hr)->get(route('payroll.import-template', $period))->assertOk();
    }

    public function test_preview_does_not_write_until_confirmed(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);

        $this->preview($period, $this->xlsx([[$line->employee_code, '80', '500000', '', '']]))->assertRedirect();
        $this->assertSame(0, $line->items()->where('is_manual', true)->count());
        $this->actingAs($this->hr)->get(route('payroll.show', $period))->assertSee('Xem trước nhập Excel')->assertSee($line->employee_code);

        $this->actingAs($this->hr)->post(route('payroll.import', $period), ['confirm' => 1])->assertRedirect();

        $line->refresh();
        $this->assertSame(500000, $line->money('bonus'));
        $this->assertSame('80.00', $line->overrides()->where('field', 'kpi_pct')->value('manual_value'));
    }

    public function test_deduction_columns_are_applied_with_note(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);

        $this->preview($period, $this->xlsx([[$line->employee_code, '', '', '200000', '100000']]));
        $this->actingAs($this->hr)->post(route('payroll.import', $period), ['confirm' => 1]);

        $line->refresh();
        $this->assertSame(300000, $line->money('deductions_after_tax'));
        $this->assertSame(3650000, $line->money('net'));
        $this->assertSame('Nhập từ file Excel', $line->items()->where('code', 'advance')->value('note'));
    }

    public function test_unknown_employee_code_is_reported_per_row(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);

        $this->preview($period, $this->xlsx([['KHONGCO', '', '100', '', ''], [$line->employee_code, 'abc', '', '', '']]));
        $page = $this->actingAs($this->hr)->get(route('payroll.show', $period));

        $page->assertSee('Dòng 2: mã nhân viên', false)->assertSee('Dòng 3: cột kpi_pct không hợp lệ');
        $this->actingAs($this->hr)->post(route('payroll.import', $period), ['confirm' => 1])->assertSessionHasErrors('file');
    }

    public function test_locked_period_blocks_import(): void
    {
        $period = $this->calculatedPeriod();
        $line = $this->firstLine($period);
        $this->periods()->lock($period, $this->admin);

        $this->preview($period, $this->xlsx([[$line->employee_code, '', '100', '', '']]))->assertStatus(422);
    }

    public function test_file_must_be_xlsx_and_small(): void
    {
        $period = $this->calculatedPeriod();

        $this->actingAs($this->hr)->postJson(route('payroll.import', $period), ['file' => UploadedFile::fake()->create('a.txt', 10, 'text/plain')])->assertStatus(422);
        $this->actingAs($this->hr)->postJson(route('payroll.import', $period), ['file' => UploadedFile::fake()->create('a.xlsx', 6000, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')])->assertStatus(422);
    }
}
