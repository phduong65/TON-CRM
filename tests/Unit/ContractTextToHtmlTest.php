<?php

namespace Tests\Unit;

use App\Services\Hr\ContractHtmlSanitizer;
use App\Services\Hr\ContractTextToHtml;
use PHPUnit\Framework\TestCase;

class ContractTextToHtmlTest extends TestCase
{
    public function test_each_line_becomes_a_paragraph_and_blank_lines_are_kept(): void
    {
        $this->assertSame('<p>A</p><p><br></p><p>B</p>', (new ContractTextToHtml)->convert("A\n\nB"));
        $this->assertSame('<p>A</p><p>B</p>', (new ContractTextToHtml)->convert("A\r\nB  "));
        $this->assertSame('<p><br></p>', (new ContractTextToHtml)->convert(''));
    }

    public function test_tokens_and_english_aliases_become_canonical_field_chips(): void
    {
        $this->assertSame(
            '<p>Ông/Bà <span data-field="ho_ten" contenteditable="false">Họ và tên</span>, MST <span data-field="ma_so_thue" contenteditable="false">Mã số thuế</span></p>',
            (new ContractTextToHtml)->convert('Ông/Bà {{employee_name}}, MST {{ COMPANY_TAX_NUMBER }}')
        );
        $this->assertSame('<p><span data-field="ho_ten" contenteditable="false">Họ và tên</span></p>', (new ContractTextToHtml)->convert('{{ho_ten}}'));
    }

    public function test_unknown_tokens_stay_as_text_and_html_is_escaped(): void
    {
        $this->assertSame('<p>{{hack}} &lt;b&gt;x&lt;/b&gt; &amp; "q"</p>', (new ContractTextToHtml)->convert('{{hack}} <b>x</b> & "q"'));
        $this->assertSame('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', (new ContractTextToHtml)->convert('<script>alert(1)</script>'));
    }

    public function test_output_is_stable_under_the_sanitizer(): void
    {
        $html = (new ContractTextToHtml)->convert("{{contract_type}}\nSố: {{contract_number}}\n\nBÊN A: {{company_name}} & cộng sự\n{{allowances}}\n{{hack}}");
        $this->assertSame($html, (new ContractHtmlSanitizer)->clean($html));
    }

    public function test_invalid_utf8_does_not_break_conversion(): void
    {
        $html = (new ContractTextToHtml)->convert("A\xC3\nViệt Nam");
        $this->assertStringContainsString('<p>Việt Nam</p>', $html);
    }
}
