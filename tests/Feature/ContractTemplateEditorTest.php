<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ContractCompanySetting;
use App\Models\ContractTemplate;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Hr\ContractDocumentService;
use App\Services\Hr\ContractFieldCatalog;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContractTemplateEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $manager;

    private User $staff;

    private Branch $branch;

    private Branch $other;

    private Employee $employee;

    private Employee $outsider;

    private EmployeeContract $contract;

    private EmployeeContract $outsiderContract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 7)->startOfDay());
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
        $this->branch = Branch::create(['code' => 'ED-A', 'name' => 'Editor A', 'is_active' => true]);
        $this->other = Branch::create(['code' => 'ED-B', 'name' => 'Editor B', 'is_active' => true]);
        $this->employee = Employee::create(['user_id' => $this->staff->id, 'branch_id' => $this->branch->id, 'name' => 'Editor Employee', 'code' => 'ED-E', 'is_active' => true]);
        EmployeeProfile::create(['employee_id' => $this->employee->id, 'identity_number' => '001099000009', 'gender' => 'male']);
        $this->outsider = Employee::create(['branch_id' => $this->other->id, 'name' => 'Editor Outsider', 'code' => 'ED-X', 'is_active' => true]);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'name' => 'Editor Manager', 'code' => 'ED-M', 'is_active' => true]);
        $this->contract = EmployeeContract::create(['employee_id' => $this->employee->id, 'number' => 'ED-01', 'type' => 'fixed_12',
            'signed_on' => '2026-12-01', 'starts_on' => '2026-12-01', 'ends_on' => '2027-11-30', 'position_title' => 'Pha chế',
            'base_salary' => 8000000, 'performance_salary' => 0, 'allowances' => []]);
        $this->outsiderContract = EmployeeContract::create(['employee_id' => $this->outsider->id, 'number' => 'ED-02', 'type' => 'fixed_12',
            'starts_on' => '2026-12-01', 'base_salary' => 7000000, 'performance_salary' => 0, 'allowances' => []]);
    }

    private function templateData(array $overrides = []): array
    {
        return array_replace(['name' => 'Mẫu HTML', 'branch_id' => $this->branch->id, 'employment_group' => 'all',
            'type_codes' => ['fixed_12'], 'content_format' => 'html',
            'content' => '<p>Bên B: <span data-field="ho_ten" contenteditable="false">Họ và tên</span></p>'], $overrides);
    }

    private function htmlTemplate(array $overrides = []): ContractTemplate
    {
        return ContractTemplate::create(array_replace(['branch_id' => $this->branch->id, 'name' => 'HTML A', 'employment_group' => 'all',
            'type_codes' => ['fixed_12'], 'content_format' => 'html',
            'content' => '<p>Bên B: <span data-field="ho_ten" contenteditable="false">Họ và tên</span></p>'], $overrides));
    }

    // ── Task 1: lưu HTML ────────────────────────────────────────────────

    public function test_store_html_template_is_sanitized_and_marked_html(): void
    {
        $this->actingAs($this->hr)->post(route('contract-templates.store'), $this->templateData([
            'content' => '<p onclick="x()">Xin chào <span data-field="employee_name">?</span><script>alert(1)</script><img src=x onerror=alert(1)></p>',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('contract-templates.index'));

        $template = ContractTemplate::where('name', 'Mẫu HTML')->firstOrFail();
        $this->assertSame('html', $template->content_format);
        $this->assertSame('<p>Xin chào <span data-field="ho_ten" contenteditable="false">?</span></p>', $template->content);
    }

    public function test_update_without_format_keeps_existing_html_format_and_sanitizes(): void
    {
        $template = $this->htmlTemplate();
        $this->actingAs($this->hr)->put(route('contract-templates.update', $template), $this->templateData([
            'name' => 'HTML A', 'content_format' => null, 'content' => '<p>Mới<script>x</script></p>',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $template->refresh();
        $this->assertSame('html', $template->content_format);
        $this->assertSame('<p>Mới</p>', $template->content);
    }

    public function test_new_template_without_format_is_stored_as_text_unchanged(): void
    {
        $this->actingAs($this->hr)->post(route('contract-templates.store'), $this->templateData([
            'content_format' => null, 'content' => "Dòng 1 <b>\n{{employee_name}}",
        ]))->assertSessionHasNoErrors();

        $template = ContractTemplate::where('name', 'Mẫu HTML')->firstOrFail();
        $this->assertSame('text', $template->content_format);
        $this->assertSame("Dòng 1 <b>\n{{employee_name}}", $template->content);
    }

    public function test_html_template_must_have_visible_text_within_limits(): void
    {
        $this->actingAs($this->hr)->post(route('contract-templates.store'), $this->templateData(['content' => '<p><br></p><script>x</script>']))
            ->assertSessionHasErrors(['content' => 'Nội dung mẫu đang trống.']);
        $this->post(route('contract-templates.store'), $this->templateData(['content' => '<p>'.str_repeat('a', 100001).'</p>']))
            ->assertSessionHasErrors(['content' => 'Nội dung mẫu tối đa 100.000 ký tự chữ.']);
        // 450.007 ký tự HTML nhưng chỉ 25.000 ký tự chữ → hợp lệ.
        $this->post(route('contract-templates.store'), $this->templateData(['content' => '<p>'.str_repeat('<strong>a</strong>', 25000).'</p>']))
            ->assertSessionHasNoErrors();
        // 560.000 ký tự HTML → vượt 500.000.
        $this->post(route('contract-templates.store'), $this->templateData(['content' => str_repeat('<p>a</p>', 70000)]))
            ->assertSessionHasErrors('content');
        $this->assertSame(1, ContractTemplate::where('name', 'Mẫu HTML')->count());
    }

    public function test_text_template_keeps_old_100000_character_limit(): void
    {
        $this->actingAs($this->hr)->post(route('contract-templates.store'), $this->templateData(['content_format' => 'text', 'content' => str_repeat('a', 100001)]))
            ->assertSessionHasErrors(['content' => 'Nội dung mẫu tối đa 100.000 ký tự.']);
    }

    public function test_saving_templates_requires_permission(): void
    {
        $this->actingAs($this->staff)->post(route('contract-templates.store'), $this->templateData())->assertForbidden();
        auth()->logout();
        $this->post(route('contract-templates.store'), $this->templateData())->assertRedirect(route('login'));
        $this->assertSame(0, ContractTemplate::where('name', 'Mẫu HTML')->count());
    }

    // ── Task 3: endpoint trình soạn ─────────────────────────────────────

    public function test_editor_converts_text_template_to_html(): void
    {
        $template = ContractTemplate::create(['branch_id' => $this->branch->id, 'name' => 'Text A', 'employment_group' => 'office',
            'type_codes' => ['fixed_12'], 'team_ids' => [], 'position_ids' => [], 'content' => "Bên B: {{employee_name}}\n\n<b>x</b>"]);

        $response = $this->actingAs($this->hr)->getJson(route('contract-templates.editor', $template))->assertOk();
        $response->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJson(['id' => $template->id, 'name' => 'Text A', 'branch_id' => $this->branch->id, 'employment_group' => 'office',
            'type_codes' => ['fixed_12'], 'content_format' => 'text', 'converted' => true, 'writable' => true,
            'update_url' => route('contract-templates.update', $template)]);
        $this->assertSame('<p>Bên B: <span data-field="ho_ten" contenteditable="false">Họ và tên</span></p><p><br></p><p>&lt;b&gt;x&lt;/b&gt;</p>', $response->json('html'));
        $this->assertSame(ContractFieldCatalog::GROUPS, $response->json('catalog.groups'));
        $this->assertSame(['key' => 'ho_ten', 'label' => 'Họ và tên', 'group' => 'employee', 'aliases' => ['employee_name'], 'sensitive' => false],
            collect($response->json('catalog.fields'))->firstWhere('key', 'ho_ten'));
        $this->assertCount(count(ContractFieldCatalog::all()), $response->json('catalog.fields'));
    }

    public function test_editor_returns_sanitized_html_for_html_template(): void
    {
        $template = $this->htmlTemplate();
        $template->forceFill(['content' => '<p>A<script>x</script><span data-field="employee_name">?</span></p>'])->save();

        $this->actingAs($this->hr)->getJson(route('contract-templates.editor', $template))->assertOk()
            ->assertJson(['content_format' => 'html', 'converted' => false,
                'html' => '<p>A<span data-field="ho_ten" contenteditable="false">?</span></p>']);
    }

    public function test_editor_respects_permission_and_branch_scope(): void
    {
        $own = $this->htmlTemplate();
        $foreign = $this->htmlTemplate(['branch_id' => $this->other->id, 'name' => 'HTML B']);
        $shared = $this->htmlTemplate(['branch_id' => null, 'name' => 'HTML chung']);

        $this->actingAs($this->manager)->getJson(route('contract-templates.editor', $own))->assertOk()->assertJson(['writable' => true]);
        $this->getJson(route('contract-templates.editor', $shared))->assertOk()->assertJson(['writable' => false]);
        $this->getJson(route('contract-templates.editor', $foreign))->assertForbidden();
        $this->actingAs($this->hr)->getJson(route('contract-templates.editor', $shared))->assertOk()->assertJson(['writable' => true]);
        $this->actingAs($this->staff)->getJson(route('contract-templates.editor', $own))->assertForbidden();
        auth()->logout();
        $this->get(route('contract-templates.editor', $own))->assertRedirect(route('login'));
    }

    // ── Task 4: thông tin công ty ───────────────────────────────────────

    private function companyData(array $overrides = []): array
    {
        return array_replace(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Editor', 'address' => '1 Phố A', 'tax_number' => '0101',
            'representative' => 'Trần B', 'representative_title' => 'Giám đốc', 'phone' => '024 1111 2222',
            'work_location' => 'Trụ sở công ty', 'pay_day' => '10', 'working_hours' => 'Thứ Hai – Thứ Sáu, 08:00–17:00'], $overrides);
    }

    public function test_company_info_saves_new_fields(): void
    {
        $this->actingAs($this->hr)->put(route('contract-company.update'), $this->companyData())->assertSessionHasNoErrors()->assertRedirect();

        $company = ContractCompanySetting::where('branch_id', $this->branch->id)->firstOrFail();
        $this->assertSame('024 1111 2222', $company->phone);
        $this->assertSame('Trụ sở công ty', $company->work_location);
        $this->assertSame(10, $company->pay_day);
        $this->assertSame('Thứ Hai – Thứ Sáu, 08:00–17:00', $company->working_hours);
        $this->get(route('contract-templates.index', ['section' => 'company']))->assertOk()
            ->assertSee('Điện thoại')->assertSee('024 1111 2222')->assertSee('Ngày 10 hằng tháng')->assertSee('Thời giờ làm việc mặc định');
    }

    public function test_company_new_fields_are_optional_and_validated(): void
    {
        $this->actingAs($this->hr)->put(route('contract-company.update'), $this->companyData(['phone' => null, 'work_location' => null, 'pay_day' => null, 'working_hours' => null]))
            ->assertSessionHasNoErrors();
        $this->assertNull(ContractCompanySetting::where('branch_id', $this->branch->id)->value('pay_day'));
        $this->put(route('contract-company.update'), $this->companyData(['pay_day' => '32']))->assertSessionHasErrors('pay_day');
        $this->put(route('contract-company.update'), $this->companyData(['pay_day' => '0']))->assertSessionHasErrors('pay_day');
        $this->put(route('contract-company.update'), $this->companyData(['phone' => str_repeat('9', 31)]))->assertSessionHasErrors('phone');
    }

    // ── Task 6: người mẫu ───────────────────────────────────────────────

    public function test_employee_lists_exclude_resigned_and_deleted_by_default(): void
    {
        $resigned = Employee::create(['branch_id' => $this->branch->id, 'name' => 'Former Sample', 'code' => 'FORMER', 'is_active' => false]);
        $deleted = Employee::create(['branch_id' => $this->branch->id, 'name' => 'Deleted Sample', 'code' => 'DELETED', 'is_active' => true]);
        $deleted->delete();

        $this->actingAs($this->hr)->getJson(route('contract-templates.samples'))
            ->assertOk()->assertJsonMissing(['employee_id' => $resigned->id])->assertJsonMissing(['employee_id' => $deleted->id]);

        $list = $this->get(route('employees.index'))->assertOk()->viewData('employees');
        $this->assertTrue($list->contains('id', $this->employee->id));
        $this->assertFalse($list->contains('id', $resigned->id));
        $this->assertFalse($list->contains('id', $deleted->id));
        $this->assertTrue($this->get(route('employees.index', ['status' => '0']))->assertOk()->viewData('employees')->contains('id', $resigned->id));
    }

    public function test_samples_are_scoped_searchable_and_limited(): void
    {
        $data = $this->actingAs($this->hr)->getJson(route('contract-templates.samples', ['q' => 'Editor E']))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->assertSame([['employee_id' => $this->employee->id, 'contract_id' => $this->contract->id, 'branch_id' => $this->branch->id,
            'label' => 'Editor Employee · ED-E · ED-01']], $data);

        $this->assertSame($this->outsider->id, $this->getJson(route('contract-templates.samples', ['q' => 'ED-X']))->json('data.0.employee_id'));
        $managerSees = collect($this->actingAs($this->manager)->getJson(route('contract-templates.samples'))->assertOk()->json('data'))->pluck('employee_id');
        $this->assertTrue($managerSees->contains($this->employee->id));
        $this->assertFalse($managerSees->contains($this->outsider->id));
        $this->assertSame('Editor Manager · ED-M', collect($this->getJson(route('contract-templates.samples', ['q' => 'Manager']))->json('data'))->first()['label']);

        foreach (range(1, 55) as $i) {
            Employee::create(['branch_id' => $this->branch->id, 'name' => sprintf('Mẫu %02d', $i), 'code' => sprintf('ED-S%02d', $i), 'is_active' => true]);
        }
        $this->assertCount(50, $this->actingAs($this->hr)->getJson(route('contract-templates.samples', ['q' => 'Mẫu']))->json('data'));
        $this->assertSame([], $this->getJson(route('contract-templates.samples', ['q' => "%' OR 1=1 --"]))->json('data'));
    }

    public function test_samples_require_permission(): void
    {
        $this->actingAs($this->staff)->getJson(route('contract-templates.samples'))->assertForbidden();
        auth()->logout();
        $this->get(route('contract-templates.samples'))->assertRedirect(route('login'));
    }

    // ── Task 7: xem trước ───────────────────────────────────────────────

    private const PREVIEW_HTML = '<p>NV: <span data-field="ho_ten">x</span> · CCCD <span data-field="so_cccd">x</span> · Số <span data-field="so_hop_dong">x</span></p>'
        .'<p data-if="phu_cap_chuc_vu">PC <span data-field="phu_cap_chuc_vu">x</span></p>'
        .'<p>Cty <span data-field="ten_cong_ty">x</span> · ĐT <span data-field="dien_thoai">x</span></p>';

    private function preview(User $user, array $data)
    {
        return $this->actingAs($user)->postJson(route('contract-templates.render-preview'), $data + ['html' => self::PREVIEW_HTML]);
    }

    public function test_preview_fills_sample_contract_and_marks_missing_company_fields(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Editor']);

        $response = $this->preview($this->hr, ['branch_id' => $this->branch->id, 'contract_id' => $this->contract->id])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['company_missing' => true, 'missing_fields' => ['Địa chỉ', 'Mã số thuế', 'Điện thoại'],
                'company_url' => route('contract-templates.index', ['section' => 'company', 'branch_id' => $this->branch->id])]);
        $html = $response->json('html');
        $this->assertStringContainsString('<span class="cf-filled">Editor Employee</span>', $html);
        $this->assertStringContainsString('<span class="cf-filled">001099000009</span>', $html);
        $this->assertStringContainsString('<span class="cf-filled">ED-01</span>', $html);
        $this->assertStringContainsString('<span class="cf-filled">Công ty Editor</span>', $html);
        $this->assertStringContainsString('ĐT <span class="cf-missing">……………………</span>', $html);
        $this->assertStringNotContainsString('PC ', $html);
        $this->assertStringNotContainsString('data-field', $html);
    }

    public function test_preview_with_complete_company_reports_nothing_missing(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Editor', 'address' => '1 Phố A', 'tax_number' => '0101', 'phone' => '024']);

        $this->preview($this->hr, ['branch_id' => $this->branch->id, 'contract_id' => $this->contract->id])->assertOk()
            ->assertJson(['company_missing' => false, 'missing_fields' => []]);
    }

    public function test_blank_preview_fills_company_only_and_keeps_conditional_paragraphs(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Editor']);

        $html = $this->preview($this->hr, ['branch_id' => $this->branch->id, 'contract_id' => $this->contract->id, 'blank' => 1])->assertOk()->json('html');
        $this->assertStringContainsString('<span class="cf-filled">Công ty Editor</span>', $html);
        $this->assertStringContainsString('NV: <span class="cf-missing">……………………</span>', $html);
        $this->assertStringContainsString('<p>PC <span class="cf-missing">……………………</span></p>', $html);
        $this->assertStringNotContainsString('Editor Employee', $html);
        $this->assertStringNotContainsString('data-if', $html);
    }

    public function test_preview_with_employee_without_contract_keeps_conditionals_and_uses_branch_name(): void
    {
        $html = $this->preview($this->hr, ['employee_id' => $this->employee->id])->assertOk()->json('html');
        $this->assertStringContainsString('<span class="cf-filled">Editor Employee</span>', $html);
        $this->assertStringContainsString('Số <span class="cf-missing">……………………</span>', $html);
        $this->assertStringContainsString('<p>PC ', $html);
        $this->assertStringContainsString('<span class="cf-filled">Editor A</span>', $html);
    }

    public function test_preview_hides_sensitive_values_without_permission(): void
    {
        $html = $this->preview($this->manager, ['contract_id' => $this->contract->id])->assertOk()->json('html');
        $this->assertStringContainsString('<span class="cf-filled">Editor Employee</span>', $html);
        $this->assertStringNotContainsString('001099000009', $html);
        $this->assertStringContainsString('CCCD <span class="cf-missing">……………………</span>', $html);
    }

    public function test_preview_sanitizes_unsaved_html(): void
    {
        $html = $this->preview($this->hr, ['blank' => 1, 'html' => '<p onclick="x()">A<script>alert(1)</script><img src=x onerror=alert(1)></p>'])->assertOk()->json('html');
        $this->assertSame('<p>A</p>', $html);
    }

    public function test_preview_respects_permission_and_scope(): void
    {
        $foreignTemplate = $this->htmlTemplate(['branch_id' => $this->other->id, 'name' => 'HTML B']);

        $this->preview($this->manager, ['contract_id' => $this->outsiderContract->id])->assertForbidden();
        $this->preview($this->manager, ['employee_id' => $this->outsider->id])->assertForbidden();
        $this->preview($this->manager, ['branch_id' => $this->other->id, 'blank' => 1])->assertForbidden();
        $this->preview($this->manager, ['template_id' => $foreignTemplate->id, 'blank' => 1])->assertForbidden();
        $this->preview($this->manager, ['blank' => 1])->assertOk();
        $this->preview($this->hr, ['contract_id' => $this->outsiderContract->id])->assertOk();
        $this->preview($this->hr, ['html' => ''])->assertStatus(422)->assertJsonValidationErrors('html');
        $this->preview($this->staff, ['blank' => 1])->assertForbidden();
        auth()->logout();
        $this->post(route('contract-templates.render-preview'), ['html' => '<p>a</p>'])->assertRedirect(route('login'));
    }

    // ── Task 9: cầu nối lập hợp đồng ────────────────────────────────────

    public function test_html_template_fills_contract_document_as_text(): void
    {
        ContractCompanySetting::create(['branch_id' => $this->branch->id, 'company_name' => 'Công ty Editor', 'pay_day' => 10]);
        $template = $this->htmlTemplate(['content' => '<p style="text-align:center"><strong>HỢP ĐỒNG</strong></p>'
            .'<p>Bên A: <span data-field="ten_cong_ty">x</span>. Bên B: <span data-field="ho_ten">x</span>, CCCD <span data-field="so_cccd">x</span></p>'
            .'<p data-if="phu_cap_chuc_vu">PC <span data-field="phu_cap_chuc_vu">x</span></p>'
            .'<p>Trả lương ngày <span data-field="ngay_tra_luong">x</span>; hiệu lực <span data-field="ngay_hieu_luc">x</span></p>']);

        app(ContractDocumentService::class)->snapshot($this->contract, $template, $this->hr);
        $this->assertSame("HỢP ĐỒNG\nBên A: Công ty Editor. Bên B: Editor Employee, CCCD 001099000009\nTrả lương ngày 10; hiệu lực 01/12/2026", $this->contract->document_content);

        app(ContractDocumentService::class)->snapshot($this->contract, $template, $this->manager);
        $this->assertStringNotContainsString('001099000009', $this->contract->document_content);
        $this->assertStringContainsString('CCCD ……………………', $this->contract->document_content);
    }

    public function test_html_template_download_is_a_blank_text_docx(): void
    {
        $template = $this->htmlTemplate(['content' => '<p>Bên B: <span data-field="ho_ten">x</span></p><p data-if="phu_cap_chuc_vu">PC</p>']);

        $response = $this->actingAs($this->hr)->get(route('contract-templates.download', $template))->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('Bên B: ……………………', $xml);
        $this->assertStringContainsString('>PC<', $xml);
        $this->assertStringNotContainsString('data-field', $xml);
    }
}
