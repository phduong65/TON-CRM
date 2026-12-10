<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContractRichTextSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_rich_text_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('contract_templates', ['content_format']));
        $this->assertTrue(Schema::hasColumns('employee_contracts', ['document_format', 'working_hours', 'probation_days']));
        $this->assertTrue(Schema::hasColumns('contract_company_settings', ['phone', 'work_location', 'pay_day', 'working_hours']));
    }

    public function test_existing_rows_default_to_text_format(): void
    {
        $id = \DB::table('contract_templates')->insertGetId([
            'name' => 'Legacy', 'type_codes' => '["indefinite"]', 'content' => 'Hello {{employee_name}}',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('text', \DB::table('contract_templates')->where('id', $id)->value('content_format'));
    }
}
