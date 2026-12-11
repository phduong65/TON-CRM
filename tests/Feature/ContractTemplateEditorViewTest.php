<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ContractTemplate;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hr\ContractFieldCatalog;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kiểm tra tĩnh trang Kho mẫu sau khi thay trình soạn (Đợt 1B): cấu trúc modal, aria, script, dữ liệu, mở lại khi lỗi. */
class ContractTemplateEditorViewTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPTS = ['contract-editor-history', 'contract-editor-fields', 'contract-editor-blocks', 'contract-editor-table', 'contract-editor-paste', 'contract-editor', 'contract-template-preview'];

    private User $hr;

    private User $manager;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->manager = User::factory()->create();
        $this->manager->assignRole('manager');
        $this->grantHrAccess($this->manager);
        $this->manager->givePermissionTo('manage-employee-contracts');
        $this->branch = Branch::create(['code' => 'VW-A', 'name' => 'View A', 'is_active' => true]);
        Employee::create(['user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'name' => 'View Manager', 'code' => 'VW-M', 'is_active' => true]);
    }

    public function test_page_renders_shared_editor_and_preview_modals(): void
    {
        $response = $this->actingAs($this->hr)->get(route('contract-templates.index'))->assertOk()
            ->assertViewMissing('contracts')
            ->assertViewHas('fieldCatalog', ContractFieldCatalog::forEditor());
        $html = $response->getContent();

        foreach (['id="contract-template-editor"', 'id="contract-template-preview"', 'data-no-esc', 'role="toolbar"', 'role="tablist"',
            'contenteditable="true"', 'role="textbox"', 'aria-multiline="true"', 'name="content_format" value="html"', 'data-editor-content',
            'name="_modal" value="contract-template-editor"', 'data-editor-method', 'role="combobox"', 'role="listbox"',
            'id="contract-field-catalog"', 'Phạm vi áp dụng nâng cao', 'Kho hợp đồng mẫu', 'Thông tin công ty'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertSame(3, substr_count($html, 'role="tab"'));
        // undo, redo, B, I, U, 4 căn lề, 2 danh sách, điều kiện, bảng
        $this->assertSame(13, substr_count($html, 'data-cmd="'));
        $this->assertSame(10, substr_count($html, 'aria-pressed="false"'));
        $this->assertStringContainsString('data-editor-url="'.route('contract-templates.editor', ['template' => '__ID__']).'"', $html);
        $this->assertStringContainsString('data-preview-url="'.route('contract-templates.render-preview').'"', $html);
        $this->assertStringContainsString('data-samples-url="'.route('contract-templates.samples').'"', $html);

        // 8 chip loại hợp đồng + 1 chip loại cũ (ẩn, chỉ hiện khi mẫu đang dùng).
        $this->assertSame(9, substr_count($html, 'name="type_codes[]"'));
        $this->assertSame(1, substr_count($html, 'data-legacy-type'));

        $response->assertSeeInOrder(array_map(fn ($s) => 'js/'.$s.'.js?v=', self::SCRIPTS), false);
        $this->assertStringNotContainsString('data-template-editor', $html, 'trình soạn textarea cũ đã bỏ');
        $this->assertStringNotContainsString('data-sample-contract', $html, 'select hợp đồng mẫu cũ đã bỏ');
        $this->assertStringNotContainsString('id="contract-editor-old"', $html);
    }

    public function test_row_actions_open_shared_modals_and_respect_write_scope(): void
    {
        $root = ContractTemplate::where('source_key', 'default-office')->firstOrFail();
        $own = ContractTemplate::create(['branch_id' => $this->branch->id, 'name' => 'Mẫu chi nhánh', 'employment_group' => 'all', 'type_codes' => ['fixed_12'],
            'content_format' => 'html', 'content' => '<p><span data-field="ho_ten" contenteditable="false">Họ và tên</span> <span data-field="so_cccd" contenteditable="false">Số CCCD</span></p>']);

        $this->actingAs($this->hr)->get(route('contract-templates.index'))->assertOk()
            ->assertSee('ContractEditor.open('.$root->id.')', false)
            ->assertSee('ContractTemplatePreview.open('.$root->id.')', false)
            ->assertSee('ContractEditor.openNew({ upload: true })', false)
            ->assertSee('2 trường ghép');

        $this->actingAs($this->manager)->get(route('contract-templates.index'))->assertOk()
            ->assertDontSee('ContractEditor.open('.$root->id.')', false)
            ->assertSee('ContractTemplatePreview.open('.$root->id.')', false)
            ->assertSee('ContractEditor.open('.$own->id.')', false);
    }

    public function test_validation_error_reopens_editor_with_escaped_old_input(): void
    {
        $this->actingAs($this->hr)->from(route('contract-templates.index'))->post(route('contract-templates.store'), [
            '_modal' => 'contract-template-editor', '_editor_template_id' => '', 'name' => 'Mẫu lỗi', 'branch_id' => $this->branch->id,
            'employment_group' => 'all', 'type_codes' => ['fixed_12'], 'content_format' => 'html',
            'content' => '<p><br></p><script>alert(1)</script>',
        ])->assertRedirect(route('contract-templates.index'))->assertSessionHasErrors('content');

        $html = $this->get(route('contract-templates.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="contract-editor-old"', $html);
        // @json mã hóa Unicode thành \uXXXX.
        $this->assertStringContainsString(trim(json_encode('Mẫu lỗi'), '"'), $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('Nội dung mẫu đang trống.', $html);
    }

    public function test_company_section_lists_all_company_fields(): void
    {
        $response = $this->actingAs($this->hr)->get(route('contract-templates.index', ['section' => 'company']))->assertOk();
        foreach (['Tên công ty', 'Địa chỉ', 'Mã số thuế', 'Điện thoại', 'Người đại diện', 'Chức vụ đại diện', 'Địa điểm làm việc', 'Ngày trả lương hằng tháng', 'Thời giờ làm việc mặc định'] as $label) {
            $response->assertSee($label);
        }
        $response->assertSee('name="pay_day"', false)->assertSee('max="31"', false);
    }

    public function test_assets_exist_and_old_textarea_partial_is_removed(): void
    {
        foreach (self::SCRIPTS as $script) {
            $this->assertFileExists(public_path('js/'.$script.'.js'));
        }
        $this->assertFileDoesNotExist(resource_path('views/hr-contracts/partials/template-modal.blade.php'));
        $css = file_get_contents(resource_path('css/app.css'));
        foreach (['.contract-a4 {', '.cf-chip {', '.cf-filled {', '.cf-missing {', '.ce-toolbar {', '.ce-popover {'] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_page_requires_permission(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->actingAs($staff)->get(route('contract-templates.index'))->assertForbidden();
    }

    public function test_all_document_surfaces_share_the_same_toolbar_stage_and_zoom(): void
    {
        $this->actingAs($this->hr);
        $editor = $this->get(route('contract-templates.index'))->assertOk()->getContent();
        foreach (['data-color="color"', 'data-color="background-color"', 'data-font-size', 'data-block-select', 'data-table-tools', 'data-doczoom-act="fit"', 'data-doczoom-stage', 'js/doc-zoom.js', 'js/doc-discard-guard.js'] as $needle) {
            $this->assertStringContainsString($needle, $editor, $needle);
        }
        // Trang xem trước mẫu dùng cùng khung + thu phóng.
        $this->assertGreaterThanOrEqual(2, substr_count($editor, 'data-doczoom-stage'));
        $contracts = $this->get(route('hr-contracts.index'))->assertOk()->getContent();
        foreach (['js/doc-zoom.js', 'js/doc-discard-guard.js', 'js/contract-doc-editor.js'] as $needle) {
            $this->assertStringContainsString($needle, $contracts, $needle);
        }
    }
}
