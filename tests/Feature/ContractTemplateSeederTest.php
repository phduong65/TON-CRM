<?php

namespace Tests\Feature;

use App\Models\ContractTemplate;
use App\Services\Hr\ContractFieldCatalog;
use App\Services\Hr\ContractHtmlSanitizer;
use App\Services\Hr\ContractRenderer;
use Database\Seeders\ContractTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractTemplateSeederTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['default-office', 'default-operations', 'default-probation', 'default-part_time', 'default-collaborator'];

    public function test_default_templates_are_full_html_documents_after_migrations(): void
    {
        $this->assertSame(self::KEYS, ContractTemplate::whereIn('source_key', self::KEYS)->orderBy('id')->pluck('source_key')->all());
        foreach (ContractTemplate::whereIn('source_key', self::KEYS)->get() as $template) {
            $this->assertSame('html', $template->content_format, $template->source_key);
            $this->assertSame($template->content, (new ContractHtmlSanitizer)->clean($template->content), $template->source_key.' phải qua bộ lọc không đổi');
            $this->assertStringContainsString('CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM', $template->content);
            $this->assertStringContainsString('Căn cứ', $template->content);
            foreach (range(1, 7) as $n) {
                $this->assertStringContainsString('Điều '.$n.'.', $template->content, $template->source_key);
            }
            $this->assertSame(2, substr_count($template->content, '(Ký, ghi rõ họ tên)'), $template->source_key);
            $this->assertStringContainsString('<table>', $template->content);
            $this->assertStringNotContainsString('{{', $template->content);
            preg_match_all('/data-(?:field|if)="([^"]+)"/', $template->content, $m);
            foreach ($m[1] as $key) {
                $this->assertSame($key, ContractFieldCatalog::resolve($key), $template->source_key.' dùng key không chuẩn '.$key);
            }
        }
    }

    public function test_part_time_root_covers_all_part_time_types(): void
    {
        $this->assertSame(['part_time', 'part_time_fixed_12', 'part_time_indefinite'], ContractTemplate::where('source_key', 'default-part_time')->value('type_codes'));
        $this->assertSame(['indefinite', 'fixed_12', 'fixed_24', 'fixed_36'], ContractTemplate::where('source_key', 'default-office')->value('type_codes'));
    }

    public function test_every_default_template_renders_without_leftover_fields(): void
    {
        foreach ((new ContractTemplateSeeder)->definitions() as $key => $definition) {
            $html = (new ContractRenderer)->render($definition['content'], [], ContractRenderer::PRINT);
            $this->assertStringNotContainsString('data-field', $html, $key);
            $this->assertStringNotContainsString('data-if', $html, $key);
        }
    }

    public function test_run_is_idempotent_and_restores_edited_roots(): void
    {
        $office = ContractTemplate::where('source_key', 'default-office')->firstOrFail();
        $office->forceFill(['content' => '<p>Đã sửa</p>', 'name' => 'Đổi tên'])->save();
        $office->delete();

        (new ContractTemplateSeeder)->run();
        (new ContractTemplateSeeder)->run();

        $this->assertSame(5, ContractTemplate::withTrashed()->whereIn('source_key', self::KEYS)->count());
        $office = ContractTemplate::where('source_key', 'default-office')->firstOrFail();
        $this->assertSame((new ContractTemplateSeeder)->definitions()['office']['content'], $office->content);
        $this->assertSame('HĐLĐ – khối văn phòng (mẫu gốc)', $office->name);
        $this->assertSame('html', $office->content_format);
    }

    public function test_upgrade_only_touches_untouched_legacy_roots(): void
    {
        ContractTemplate::where('source_key', 'default-office')->update(['content' => ContractTemplateSeeder::LEGACY_CONTENT, 'content_format' => 'text', 'type_codes' => json_encode(['indefinite'])]);
        ContractTemplate::where('source_key', 'default-operations')->update(['content' => 'Mẫu đã sửa {{employee_name}}', 'content_format' => 'text']);

        $this->assertSame(1, (new ContractTemplateSeeder)->upgradeLegacy());

        $office = ContractTemplate::where('source_key', 'default-office')->firstOrFail();
        $this->assertSame('html', $office->content_format);
        $this->assertSame(['indefinite', 'fixed_12', 'fixed_24', 'fixed_36'], $office->type_codes);
        $operations = ContractTemplate::where('source_key', 'default-operations')->firstOrFail();
        $this->assertSame('text', $operations->content_format);
        $this->assertSame('Mẫu đã sửa {{employee_name}}', $operations->content);
        $this->assertSame(0, (new ContractTemplateSeeder)->upgradeLegacy());
    }

    public function test_legacy_content_matches_previous_seeder_text(): void
    {
        $this->assertSame(1148, strlen(ContractTemplateSeeder::LEGACY_CONTENT));
        $this->assertStringStartsWith("{{contract_type}}\nSố: {{contract_number}}\n\nBÊN A: {{company_name}}", ContractTemplateSeeder::LEGACY_CONTENT);
        $this->assertStringEndsWith('ĐẠI DIỆN CÔNG TY                                      NGƯỜI LAO ĐỘNG', ContractTemplateSeeder::LEGACY_CONTENT);
    }
}
