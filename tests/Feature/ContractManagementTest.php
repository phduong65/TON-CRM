<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ContractCompanySetting;
use App\Models\ContractTemplate;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\ContractDocumentService;
use App\Services\Hr\HrReminderService;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ContractManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $staff;

    private User $manager;

    private Employee $employee;

    private Employee $outsider;

    private Branch $branch;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 23)->startOfDay());
        Bus::fake();
        Storage::fake('local');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        $this->manager->givePermissionTo('manage-employee-contracts');
        $this->branch = Branch::create(['code' => 'CON-A', 'name' => 'Contract A', 'is_active' => true]);
        $other = Branch::create(['code' => 'CON-B', 'name' => 'Contract B', 'is_active' => true]);
        $this->team = Team::create(['branch_id' => $this->branch->id, 'code' => 'CON-T', 'name' => 'Service', 'is_active' => true]);
        $this->employee = Employee::create(['user_id' => $this->staff->id, 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'name' => 'Contract Employee', 'code' => 'CON-E', 'is_active' => true, 'is_office' => false]);
        $this->outsider = Employee::create(['branch_id' => $other->id, 'name' => 'Contract Private', 'code' => 'CON-X', 'is_active' => true]);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'name' => 'Manager', 'code' => 'CON-M', 'is_active' => true]);
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['employee_id' => $this->employee->id, 'number' => 'CON-01', 'type' => 'indefinite',
            'drafted_on' => '2026-01-01', 'signed_on' => '2026-01-02', 'starts_on' => '2026-01-03',
            'base_salary' => '10.000.000', 'performance_salary' => '15.000.000',
            'allowances' => [
                ['name' => 'Chức vụ', 'amount' => '3.000.000', 'unit' => 'monthly', 'insured' => 1, 'prorated' => 0],
                ['name' => 'Điện thoại', 'amount' => 500000, 'unit' => 'monthly', 'insured' => 0, 'prorated' => 1],
                ['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => 0, 'prorated' => 1],
            ]], $overrides);
    }

    private function createContract(array $overrides = []): EmployeeContract
    {
        $this->actingAs($this->hr)->post(route('hr-contracts.store'), $this->data($overrides))->assertSessionHasNoErrors()->assertRedirect();

        return EmployeeContract::where('number', $overrides['number'] ?? 'CON-01')->firstOrFail();
    }

    public function test_contracts_can_be_filtered_by_branch_in_both_views_and_export(): void
    {
        $first = $this->createContract();
        $second = $this->createContract(['employee_id' => $this->outsider->id, 'number' => 'CON-OTHER']);
        foreach (['register', 'signed'] as $section) {
            $this->actingAs($this->hr)->get(route('hr-contracts.index', ['section' => $section, 'branch_id' => $this->branch->id]))
                ->assertOk()->assertViewHas('contracts', fn ($contracts) => $contracts->pluck('id')->all() === [$first->id])
                ->assertSee('Chi nhánh')->assertSee('branch_id='.$this->branch->id, false);
        }
        $this->actingAs($this->manager)->get(route('hr-contracts.index', ['branch_id' => $this->outsider->branch_id]))
            ->assertOk()->assertViewHas('contracts', fn ($contracts) => $contracts->isEmpty());

        Excel::fake();
        $this->actingAs($this->hr)->get(route('hr-contracts.export', ['branch_id' => $this->branch->id]))->assertOk();
        Excel::assertDownloaded('so-hop-dong.xlsx', fn ($export) => $export->collection()->pluck(0)->all() === [$first->number]
            && ! $export->collection()->pluck(0)->contains($second->number));
    }

    public function test_full_contract_stores_salary_allowances_company_snapshot_and_private_document(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Company Snapshot', 'representative' => 'Test Representative']);
        $contract = $this->createContract();
        $this->assertSame(28500000.0, $contract->monthlyTotal());
        $this->assertSame(13000000.0, $contract->insuranceSalary());
        $this->assertSame('default-operations', $contract->template->source_key);
        $this->assertStringContainsString('Company Snapshot', $contract->document_content);
        $this->assertStringContainsString('28.500.000', $contract->document_content);
        $this->assertStringNotContainsString('{{employee_name}}', $contract->document_content);
        $this->assertNotSame($contract->document_content, DB::table('employee_contracts')->where('id', $contract->id)->value('document_content'));
        $this->get(route('hr-contracts.index'))->assertOk()->assertSee('Ngày lập')->assertSee('Bản ký')->assertSee('10.000.000');
    }

    public function test_status_is_date_based_and_termination_does_not_deactivate_employee(): void
    {
        $contract = $this->createContract(['ends_on' => '2026-11-29']);
        $this->assertSame('expiring', $contract->statusKey());
        $this->assertStringContainsString('còn 6 ngày', $contract->statusLabel());
        $this->post(route('hr-contracts.terminate', $contract), ['terminated_on' => '2026-11-23', 'termination_reason' => 'Thỏa thuận kết thúc'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('hr-contracts.terminate', $contract), ['terminated_on' => '2026-11-23', 'termination_reason' => 'Duplicate'])->assertRedirect();
        $this->assertSame('terminated', $contract->fresh()->statusKey());
        $this->assertTrue($this->employee->fresh()->is_active);
        $this->assertSame(1, Activity::where('description', 'terminated_employee_contract')->count());
        app(HrReminderService::class)->run();
        $this->assertSame(0, Notification::where('type', 'hr_contract')->count());
        $this->get(route('hr-contracts.index', ['status' => 'expiring']))->assertDontSee('CON-01');
        $this->get(route('hr-contracts.index', ['status' => 'terminated']))->assertSee('CON-01');
    }

    public function test_expiry_is_inclusive_and_scheduled_contracts_are_not_active(): void
    {
        $contract = $this->createContract(['ends_on' => '2026-11-23']);
        $this->assertSame('expiring', $contract->statusKey());
        $contract->ends_on = today()->subDay();
        $this->assertSame('expired', $contract->statusKey());
        $contract->ends_on = null;
        $contract->starts_on = today()->addDay();
        $this->assertSame('scheduled', $contract->statusKey());
        $contract->starts_on = today();
        $this->assertSame('active', $contract->statusKey());
    }

    public function test_multiple_signed_files_are_private_and_archived_contracts_are_not_downloadable(): void
    {
        $contract = $this->createContract(['files' => [UploadedFile::fake()->create('signed-one.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('signed-two.pdf', 10, 'application/pdf')]]);
        $this->assertSame(2, $contract->files()->count());
        $file = $contract->files()->firstOrFail();
        Storage::disk('local')->assertExists($file->file_path);
        $this->actingAs($this->staff)->get(route('hr-contract-files.download', $file))->assertDownload('signed-one.pdf');
        $outsider = User::factory()->create();
        $outsider->assignRole('staff');
        $this->actingAs($outsider)->get(route('hr-contract-files.download', $file))->assertForbidden();
        $this->actingAs($this->hr)->delete(route('hr-contracts.destroy', $contract))->assertRedirect();
        $this->get(route('hr-contract-files.download', $file))->assertNotFound();
    }

    public function test_signed_archive_counts_and_filters_respect_employee_scope(): void
    {
        $signed = $this->createContract(['files' => [UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf')]]);
        $missing = $this->createContract(['number' => 'CON-02']);
        $this->createContract(['employee_id' => $this->outsider->id, 'number' => 'PRIVATE-CONTRACT', 'files' => [UploadedFile::fake()->create('private.pdf', 10, 'application/pdf')]]);

        $this->actingAs($this->manager)->get(route('hr-contracts.index', ['section' => 'signed']))->assertOk()
            ->assertViewHas('summary', ['files' => 1, 'signed' => 1, 'missing' => 1])
            ->assertDontSee('PRIVATE-CONTRACT');
        $this->get(route('hr-contracts.index', ['section' => 'signed', 'signed_status' => 'has']))->assertOk()
            ->assertViewHas('contracts', fn ($contracts) => $contracts->pluck('id')->all() === [$signed->id]);
        $this->get(route('hr-contracts.index', ['section' => 'signed', 'signed_status' => 'missing']))->assertOk()
            ->assertViewHas('contracts', fn ($contracts) => $contracts->pluck('id')->all() === [$missing->id]);
    }

    public function test_signed_file_preview_is_scoped_and_rejects_unsupported_types(): void
    {
        $contract = $this->createContract(['files' => [UploadedFile::fake()->image('signed.png'), UploadedFile::fake()->create('document.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')]]);
        $image = $contract->files()->where('file_name', 'signed.png')->firstOrFail();
        $document = $contract->files()->where('file_name', 'document.docx')->firstOrFail();

        $this->actingAs($this->manager)->get(route('hr-contract-files.preview', $image))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('hr-contract-files.preview', $document))->assertStatus(422);
        $other = User::factory()->create();
        $other->assignRole('staff');
        $this->actingAs($other)->get(route('hr-contract-files.preview', $image))->assertForbidden();
        $this->actingAs($this->hr)->delete(route('hr-contracts.destroy', $contract))->assertRedirect();
        $this->get(route('hr-contract-files.preview', $image))->assertNotFound();
    }

    public function test_docx_and_excel_can_be_uploaded_and_previewed_as_escaped_content(): void
    {
        $word = app(ContractDocumentService::class)->word('Nội dung hợp đồng <script>alert(1)</script>', 'signed');
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', 'Dữ liệu hợp đồng');
        $book->getActiveSheet()->setCellValue('A2', 1234.5);
        $book->getActiveSheet()->getStyle('A2')->getNumberFormat()->setFormatCode('#,##0.00');
        $path = tempnam(sys_get_temp_dir(), 'contract-preview-');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
            $contract = $this->createContract(['files' => [
                UploadedFile::fake()->createWithContent('signed.docx', file_get_contents($word->getFile()->getPathname())),
                UploadedFile::fake()->createWithContent('signed.xlsx', file_get_contents($path)),
            ]]);
            $docx = $contract->files()->where('file_name', 'signed.docx')->firstOrFail();
            $xlsx = $contract->files()->where('file_name', 'signed.xlsx')->firstOrFail();
            $this->get(route('hr-contract-files.preview', $docx))->assertOk()->assertSee('Nội dung hợp đồng')
                ->assertDontSee('<script>alert(1)</script>', false);
            $this->get(route('hr-contract-files.preview', $xlsx))->assertOk()->assertSee('Dữ liệu hợp đồng')->assertSee('1,234.50');
        } finally {
            $book->disconnectWorksheets();
            @unlink($path);
        }
    }

    public function test_draft_preview_does_not_save_file_and_respects_scope(): void
    {
        $contract = $this->createContract();
        $document = app(ContractDocumentService::class)->word('Bản nháp hợp đồng', 'draft');
        $content = file_get_contents($document->getFile()->getPathname());
        $this->actingAs($this->manager)->post(route('hr-contracts.preview-upload', $contract), [
            'files' => [UploadedFile::fake()->createWithContent('draft.docx', $content)],
        ])->assertOk()->assertSee('Bản nháp hợp đồng');
        $this->assertSame(0, $contract->files()->count());

        $other = $this->createContract(['employee_id' => $this->outsider->id, 'number' => 'PRIVATE-DRAFT']);
        $this->actingAs($this->manager)->post(route('hr-contracts.preview-upload', $other), [
            'files' => [UploadedFile::fake()->createWithContent('draft.docx', $content)],
        ])->assertForbidden();
        $this->actingAs($this->staff)->post(route('hr-contracts.preview-upload', $contract), [
            'files' => [UploadedFile::fake()->createWithContent('draft.docx', $content)],
        ])->assertForbidden();
    }

    public function test_thumbnail_is_private_and_upload_rejects_mismatched_type(): void
    {
        $contract = $this->createContract(['files' => [UploadedFile::fake()->image('large.png', 1200, 900)]]);
        $file = $contract->files()->firstOrFail();
        $this->actingAs($this->manager)->get(route('hr-contract-files.thumbnail', $file))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $thumb = 'hr/contract-thumbnails/'.hash('sha256', $file->file_path).'.jpg';
        Storage::disk('local')->assertExists($thumb);
        [$width, $height] = getimagesize(Storage::disk('local')->path($thumb));
        $this->assertLessThanOrEqual(480, max($width, $height));

        $other = User::factory()->create();
        $other->assignRole('staff');
        $this->actingAs($other)->get(route('hr-contract-files.thumbnail', $file))->assertForbidden();
        $this->actingAs($this->manager)->postJson(route('hr-contracts.files', $contract), [
            'files' => [$this->realFileWithWrongExtension()],
        ])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $this->assertSame(1, $contract->files()->count());
    }

    /** Tệp PNG thật nhưng đặt đuôi .pdf (fake() báo MIME theo đuôi nên không dùng được cho ca này). */
    private function realFileWithWrongExtension(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'wrong');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, 'wrong.pdf', null, null, true);
    }

    public function test_invalid_allowances_cannot_be_saved_and_removing_all_allowances_clears_them(): void
    {
        $this->actingAs($this->hr)->post(route('hr-contracts.store'), $this->data(['allowances' => [['name' => 'Bad', 'amount' => -1, 'unit' => 'workday', 'insured' => 1, 'prorated' => 1]]]))->assertSessionHasErrors(['allowances.0.amount', 'allowances.0.insured']);
        $this->assertSame(0, EmployeeContract::count());
        $contract = $this->createContract();
        $this->put(route('hr-contracts.update', $contract), $this->data(['allowances' => null]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(25000000.0, $contract->fresh()->monthlyTotal());
    }

    public function test_department_template_has_priority_and_contract_document_survives_template_changes(): void
    {
        $template = ContractTemplate::create(['branch_id' => $this->branch->id, 'name' => 'Service template', 'employment_group' => 'operations', 'type_codes' => ['indefinite'], 'team_ids' => [$this->team->id], 'content' => 'Service agreement: {{employee_name}} · {{base_salary}}']);
        $contract = $this->createContract();
        $this->assertSame($template->id, $contract->template_id);
        $text = $contract->document_content;
        $template->update(['content' => 'Changed template']);
        $this->assertSame($text, $contract->fresh()->document_content);
        $other = ContractTemplate::create(['branch_id' => $this->outsider->branch_id, 'name' => 'Private template', 'employment_group' => 'all', 'type_codes' => ['indefinite'], 'content' => 'Private']);
        $this->post(route('hr-contracts.store'), $this->data(['number' => 'CON-02', 'template_id' => $other->id]))->assertSessionHasErrors('template_id');
    }

    public function test_template_library_mutations_and_company_settings_are_scoped(): void
    {
        $root = ContractTemplate::where('source_key', 'default-office')->firstOrFail();
        $this->actingAs($this->manager)->get(route('contract-templates.index'))->assertOk()->assertSee('Kho hợp đồng mẫu');
        $this->delete(route('contract-templates.destroy', $root))->assertForbidden();
        $this->post(route('contract-templates.duplicate', $root))->assertRedirect();
        $copy = ContractTemplate::whereNull('source_key')->firstOrFail();
        $this->assertSame($this->branch->id, $copy->branch_id);
        $this->post(route('contract-templates.restore'))->assertForbidden();
        $this->put(route('contract-company.update'), ['branch_id' => $this->outsider->branch_id, 'company_name' => 'No access'])->assertForbidden();
        $this->actingAs($this->staff)->get(route('contract-templates.index'))->assertForbidden();
    }

    public function test_excel_export_keeps_employee_scope_and_filters(): void
    {
        $this->createContract();
        $this->createContract(['employee_id' => $this->outsider->id, 'number' => 'PRIVATE-CONTRACT']);
        Excel::fake();
        // Đổi nghiệp vụ (đã duyệt): xuất sổ hợp đồng là trang quản trị Nhân sự — nhân viên thường không còn vào được (không access-hr).
        $this->actingAs($this->staff)->get(route('hr-contracts.export'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('hr-contracts.export'))->assertOk();
        Excel::assertDownloaded('so-hop-dong.xlsx', function ($export) {
            return $export->collection()->count() === 1 && $export->collection()->first()[0] === 'CON-01';
        });
    }

    public function test_import_is_atomic_and_uses_scoped_employee_codes(): void
    {
        $csv = "employee_code,number,type,starts_on,base_salary\nCON-E,IMPORT-01,indefinite,2026-01-01,5000000\nCON-X,IMPORT-02,indefinite,2026-01-01,6000000\n";
        $this->actingAs($this->manager)->post(route('hr-contracts.import'), ['file' => UploadedFile::fake()->createWithContent('contracts.csv', $csv)])->assertSessionHasErrors('file');
        $this->assertSame(0, EmployeeContract::count());
        $csv = "employee_code,number,type,starts_on,base_salary\nCON-E,IMPORT-01,indefinite,2026-01-01,5000000\n";
        $this->post(route('hr-contracts.import'), ['file' => UploadedFile::fake()->createWithContent('contracts.csv', $csv)])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('employee_contracts', ['number' => 'IMPORT-01', 'base_salary' => 5000000]);
    }

    public function test_generated_word_is_a_valid_docx_with_filled_snapshot(): void
    {
        $contract = $this->createContract();
        $response = $this->get(route('hr-contracts.document', $contract))->assertDownload('con-01.docx');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('Contract Employee', $xml);
        $this->assertStringNotContainsString('{{employee_name}}', $xml);
        $private = $this->createContract(['employee_id' => $this->outsider->id, 'number' => 'PRIVATE-02']);
        $this->actingAs($this->manager)->post(route('hr-contracts.terminate', $private), ['terminated_on' => '2026-11-23', 'termination_reason' => 'No'])->assertForbidden();
    }

    public function test_template_word_upload_reads_placeholders_and_preserves_source_privately(): void
    {
        $response = app(ContractDocumentService::class)->word('Agreement {{employee_name}}', 'template');
        $file = UploadedFile::fake()->createWithContent('template.docx', file_get_contents($response->getFile()->getPathname()));
        $this->actingAs($this->hr)->post(route('contract-templates.store'), [
            'name' => 'Uploaded Word', 'branch_id' => $this->branch->id, 'employment_group' => 'all',
            'type_codes' => ['indefinite'], 'content' => 'Initial content', 'file' => $file, 'read_word_content' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $template = ContractTemplate::where('name', 'Uploaded Word')->firstOrFail();
        $this->assertSame('Agreement {{employee_name}}', $template->content);
        Storage::disk('local')->assertExists($template->file_path);
        $this->get(route('contract-templates.download', ['template' => $template, 'source' => 1]))->assertDownload('template.docx');
        $this->put(route('contract-templates.update', $template), [
            'name' => 'Edited Word', 'branch_id' => $this->branch->id, 'employment_group' => 'all',
            'type_codes' => ['indefinite'], 'content' => 'Edited {{employee_name}}',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Edited {{employee_name}}', $template->fresh()->content);
        $this->get(route('contract-templates.index', ['section' => 'company']))->assertOk()->assertSee('Thông tin công ty');
    }

    public function test_empty_optional_salaries_are_zero_and_additional_signed_files_append(): void
    {
        $contract = $this->createContract(['base_salary' => null, 'performance_salary' => null, 'allowances' => []]);
        $this->assertSame(0.0, $contract->monthlyTotal());
        $this->post(route('hr-contracts.files', $contract), ['files' => [UploadedFile::fake()->create('extra.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $contract->files()->count());
        $this->post(route('hr-contracts.files', $contract), ['files' => [UploadedFile::fake()->create('extra-2.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $contract->files()->count());
    }

    public function test_new_contract_document_is_stored_as_formal_html_and_served_to_the_modal(): void
    {
        $contract = $this->createContract();
        $this->assertSame('html', $contract->document_format);
        $json = $this->get(route('hr-contracts.document-html', $contract))->assertOk()->json();
        $this->assertTrue($json['can_customize']);
        $this->assertTrue($json['can_fill']);
        $this->assertFalse($json['generated']);
        $this->assertStringContainsString('CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM', $json['html']);
        $this->assertStringContainsString('text-align:center', $json['html']);
        $this->assertStringContainsString('Contract Employee', $json['html']);
    }

    public function test_legacy_text_contract_is_rendered_from_matching_template_without_saving(): void
    {
        $contract = $this->createContract(['type' => 'probation']);
        $contract->forceFill(['document_format' => 'text', 'document_content' => 'Văn bản cũ dạng text', 'template_id' => null])->save();
        $json = $this->get(route('hr-contracts.document-html', $contract))->assertOk()->json();
        $this->assertTrue($json['generated']);
        $this->assertStringContainsString('HỢP ĐỒNG THỬ VIỆC', $json['html']);
        $this->assertStringContainsString('text-align:center', $json['html']);
        $contract->refresh();
        $this->assertSame('text', $contract->document_format);
        $this->assertSame('Văn bản cũ dạng text', $contract->document_content);
    }

    public function test_contract_document_can_be_edited_and_is_sanitized(): void
    {
        $contract = $this->createContract();
        $this->put(route('hr-contracts.document.update', $contract), ['html' => '<p style="text-align:center">Quốc hiệu đã sửa</p><script>alert(1)</script><p onclick="x()">Nội dung</p>'])
            ->assertOk()->assertJsonPath('html', '<p style="text-align:center">Quốc hiệu đã sửa</p><p>Nội dung</p>')->assertJsonPath('custom', true);
        $contract->refresh();
        $this->assertSame('html', $contract->document_format);
        $this->assertTrue((bool) $contract->document_custom);
        $this->assertStringNotContainsString('script', $contract->document_content);
        $this->assertStringContainsString('Quốc hiệu đã sửa', $this->get(route('hr-contracts.document-html', $contract))->json('html'));
        $this->assertTrue(Activity::where('description', 'customized_contract_document')->exists());
        $this->put(route('hr-contracts.document.update', $contract), ['html' => '<p><br></p>'])->assertStatus(422);
    }

    public function test_contract_document_edit_requires_permission(): void
    {
        $contract = $this->createContract();
        $this->actingAs($this->staff)->put(route('hr-contracts.document.update', $contract), ['html' => '<p>X</p>'])->assertForbidden();
        $this->assertStringNotContainsString('<p>X</p>', (string) $contract->fresh()->document_content);
    }

    public function test_fields_can_be_filled_without_changing_contract_text_and_survive_contract_edits(): void
    {
        $contract = $this->createContract(['type' => 'probation']);
        $before = $this->get(route('hr-contracts.document-html', $contract))->json();
        $this->assertTrue($before['can_fill']);
        $missing = collect($before['fields'])->firstWhere('key', 'dia_chi_tru_so');
        $this->assertTrue($missing['missing']);
        $res = $this->put(route('hr-contracts.document.fields', $contract), ['fields' => ['dia_chi_tru_so' => '12 Lê Lợi, Quận 1', 'trinh_do' => 'Đại học']])->assertOk();
        $this->assertStringContainsString('12 Lê Lợi, Quận 1', $res->json('html'));
        $this->assertFalse(collect($res->json('fields'))->firstWhere('key', 'dia_chi_tru_so')['missing']);
        $this->assertFalse((bool) $contract->fresh()->document_custom);
        // Nội dung ngoài các trường không đổi: cùng văn bản nếu bỏ giá trị trường.
        $strip = fn ($html) => preg_replace('~<span data-field="[^"]+"[^>]*>.*?</span>~su', '', $html);
        $this->assertSame($strip($before['html']), $strip($res->json('html')));
        // Sửa hợp đồng (đổi lương) làm mới văn bản nhưng giữ thông tin đã điền cho trường hệ thống không có.
        $this->put(route('hr-contracts.update', $contract), $this->data(['type' => 'probation', 'base_salary' => '12.000.000']))->assertSessionHasNoErrors();
        $html = $this->get(route('hr-contracts.document-html', $contract))->json('html');
        $this->assertStringContainsString('12 Lê Lợi, Quận 1', $html);
        $this->assertStringContainsString('12.000.000', $html);
        // Xoá giá trị về dấu chấm.
        $this->put(route('hr-contracts.document.fields', $contract), ['fields' => ['trinh_do' => '']])->assertOk();
        $this->assertTrue(collect($this->get(route('hr-contracts.document-html', $contract))->json('fields'))->firstWhere('key', 'trinh_do')['missing']);
        $this->put(route('hr-contracts.document.fields', $contract), ['fields' => ['khong_ton_tai' => 'x']])->assertStatus(422);
        $this->actingAs($this->staff)->put(route('hr-contracts.document.fields', $contract), ['fields' => ['trinh_do' => 'x']])->assertForbidden();
    }

    public function test_customized_document_is_kept_on_contract_edit_and_can_be_reset_to_template(): void
    {
        $contract = $this->createContract(['type' => 'probation']);
        $this->put(route('hr-contracts.document.update', $contract), ['html' => '<p>Bản riêng cho nhân viên đặc biệt</p>'])->assertOk();
        $this->put(route('hr-contracts.update', $contract), $this->data(['type' => 'probation', 'base_salary' => '13.000.000']))->assertSessionHasNoErrors();
        $this->assertStringContainsString('Bản riêng cho nhân viên đặc biệt', $this->get(route('hr-contracts.document-html', $contract))->json('html'));
        // Mẫu chung không bị đổi bởi bản riêng.
        $this->assertStringNotContainsString('Bản riêng', (string) ContractTemplate::whereKey($contract->template_id)->value('content'));
        $res = $this->post(route('hr-contracts.document.reset', $contract))->assertOk()->assertJsonPath('custom', false);
        $this->assertStringContainsString('HỢP ĐỒNG THỬ VIỆC', $res->json('html'));
        $this->assertStringNotContainsString('Bản riêng cho', $res->json('html'));
        $this->actingAs($this->staff)->post(route('hr-contracts.document.reset', $contract))->assertForbidden();
    }

    public function test_every_catalog_field_shows_the_stored_employee_company_and_contract_data(): void
    {
        \App\Models\EmployeeProfile::create(['employee_id' => $this->employee->id, 'gender' => 'female', 'date_of_birth' => '1995-04-20', 'identity_number' => '079095001234', 'identity_issued_on' => '2021-05-06', 'address' => '99 Nguyễn Huệ', 'education_level' => 'Cử nhân', 'bank_name' => 'Vietcombank', 'bank_account' => '0011223344']);
        $this->employee->update(['phone' => '0901234567', 'email' => 'nv@example.test']);
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Thử', 'address' => '1 Trần Hưng Đạo', 'tax_number' => '0312345678', 'representative' => 'Nguyễn Văn A', 'representative_title' => 'Giám đốc', 'phone' => '02838000000', 'work_location' => 'Tầng 3 Tòa nhà X', 'pay_day' => 5, 'working_hours' => '08:00 - 17:00']);
        $contract = $this->createContract(['type' => 'probation', 'position_title' => 'Phục vụ', 'ends_on' => '2026-03-03']);
        $html = $this->get(route('hr-contracts.document-html', $contract))->json('html');
        foreach (['Công ty Thử', '1 Trần Hưng Đạo', '0312345678', 'Nguyễn Văn A', 'Giám đốc', '02838000000', 'Tầng 3 Tòa nhà X', 'Contract Employee', 'Nữ', '20/04/1995', '079095001234', '06/05/2021', '99 Nguyễn Huệ', '0901234567', 'nv@example.test', 'Cử nhân', 'Vietcombank', '0011223344', 'Phục vụ', 'Service', '10.000.000', '08:00 - 17:00'] as $expected) {
            $this->assertStringContainsString($expected, $html, "Thiếu dữ liệu: {$expected}");
        }
        $this->assertSame([], collect($this->get(route('hr-contracts.document-html', $contract))->json('fields'))->where('missing', true)->pluck('key')->diff(['ngay_ky', 'ngay_ky_chu', 'ngay_het_han', 'ngay_het_han_chu'])->values()->all());
    }

    public function test_word_download_keeps_alignment_bold_and_signature_table(): void
    {
        $contract = $this->createContract(['type' => 'probation']);
        $response = $this->get(route('hr-contracts.document', $contract))->assertDownload('con-01.docx');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $styles = $zip->getFromName('word/styles.xml');
        $zip->close();
        $this->assertNotFalse(simplexml_load_string($xml), 'document.xml phải là XML hợp lệ');
        $this->assertNotFalse(simplexml_load_string($styles));
        $this->assertStringContainsString('<w:jc w:val="center"/>', $xml);
        $this->assertStringContainsString('<w:jc w:val="both"/>', $xml);
        $this->assertStringContainsString('<w:b/>', $xml);
        $this->assertStringContainsString('<w:tbl>', $xml);
        $this->assertStringContainsString('CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM', $xml);
        $this->assertStringContainsString('NGƯỜI THỬ VIỆC', $xml);
        $this->assertStringContainsString('Contract Employee', $xml);
        $this->assertStringEndsWith('</w:body></w:document>', substr($xml, strpos($xml, '</w:tbl>')));
    }
}
