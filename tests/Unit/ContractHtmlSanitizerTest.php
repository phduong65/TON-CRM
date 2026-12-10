<?php

namespace Tests\Unit;

use App\Services\Hr\ContractHtmlSanitizer;
use PHPUnit\Framework\TestCase;

class ContractHtmlSanitizerTest extends TestCase
{
    private function clean(string $html): string
    {
        return (new ContractHtmlSanitizer)->clean($html);
    }

    public function test_script_and_event_handlers_are_removed(): void
    {
        $this->assertSame('<p>Xin chào <b>đậm</b></p>', $this->clean('<p>Xin chào <script>alert(1)</script><b onclick="x()">đậm</b></p>'));
    }

    public function test_dangerous_elements_and_links_are_removed(): void
    {
        $this->assertSame('l', $this->clean('<a href="javascript:alert(1)">l</a><img src=x onerror=alert(1)>'));
        $this->assertSame('', $this->clean('<iframe src="//evil"></iframe><style>*{}</style><form><input></form>'));
    }

    public function test_style_is_whitelisted(): void
    {
        $this->assertSame('<p style="text-align:center">a</p>', $this->clean('<p style="text-align:center;color:red;background:url(javascript:1)">a</p>'));
        $this->assertSame('<p style="font-size:13pt;line-height:1.25">a</p>', $this->clean('<p style="font-size:13pt;line-height:1.25">a</p>'));
        $this->assertSame('<p>a</p>', $this->clean('<p style="font-size:99pt;line-height:9">a</p>'));
        $this->assertSame('<p>a</p>', $this->clean('<p style="width:expression(alert(1))">a</p>'));
    }

    public function test_field_chip_is_normalised_to_canonical_key(): void
    {
        $this->assertSame(
            '<p><span data-field="ten_cong_ty" contenteditable="false">x</span></p>',
            $this->clean('<p><span data-field="company_name">x</span></p>')
        );
    }

    public function test_unknown_field_chip_keeps_text_only(): void
    {
        $this->assertSame('<p>Tên</p>', $this->clean('<p><span data-field="hack">Tên</span></p>'));
        $this->assertSame('<p>Tên</p>', $this->clean('<p><b data-field="ho_ten">Tên</b></p>'));
    }

    public function test_data_if_is_validated(): void
    {
        $this->assertSame(
            '<p data-if="phu_cap_chuc_vu">a</p><p>b</p>',
            $this->clean('<p data-if="phu_cap_chuc_vu">a</p><p data-if="bad">b</p>')
        );
    }

    public function test_table_attributes(): void
    {
        $this->assertSame(
            '<table><tr><td colspan="2" style="width:50%">x</td></tr></table>',
            $this->clean('<table><tr><td colspan="2" style="width:50%">x</td></tr></table>')
        );
        $this->assertSame('<table><tr><td>x</td></tr></table>', $this->clean('<table><tr><td colspan="999">x</td></tr></table>'));
    }

    public function test_comments_and_unknown_tags_are_unwrapped(): void
    {
        $this->assertSame('<p>a b</p>', $this->clean('<p>a<!-- ghost --> <font color="red">b</font></p>'));
    }

    public function test_vietnamese_text_is_preserved(): void
    {
        $this->assertSame('<p>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM</p>', $this->clean('<p>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM</p>'));
    }

    public function test_empty_input(): void
    {
        $this->assertSame('', $this->clean('   '));
    }

    public function test_invalid_utf8_does_not_corrupt_following_text(): void
    {
        $out = $this->clean('<p>CỘNG HÒA</p><p>xÃ</p><p>Việt Nam</p>');
        $this->assertStringContainsString('<p>Việt Nam</p>', $out);
        $this->assertStringContainsString('<p>CỘNG HÒA</p>', $out);
    }

    public function test_data_sensitive_only_kept_on_span_and_forced_to_one(): void
    {
        $this->assertSame('<p>a</p>', $this->clean('<p data-sensitive="javascript:alert(1)">a</p>'));
        $this->assertSame('<span data-sensitive="1">a</span>', $this->clean('<span data-sensitive="zzz">a</span>'));
    }

    public function test_svg_math_xmp_noscript_are_neutralised(): void
    {
        $this->assertSame('<p>a</p>', $this->clean('<p>a</p><svg><style>*{}</style><a xlink:href="javascript:1"><text>t</text></a></svg>'));
        $this->assertSame('<p>a</p>', $this->clean('<p>a</p><math><mi xlink:href="javascript:1">x</mi></math>'));
        foreach (['<xmp><img src=x onerror=alert(1)></xmp>', '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'] as $payload) {
            $out = $this->clean('<p>a</p>'.$payload);
            $this->assertStringNotContainsString('<img', $out);
            $this->assertStringNotContainsString('<xmp', $out);
            $this->assertStringNotContainsString('<noscript', $out);
        }
    }

    public function test_entity_in_attribute_is_resolved_to_canonical_key(): void
    {
        $this->assertSame(
            '<p><span data-field="ho_ten" contenteditable="false">x</span></p>',
            $this->clean('<p><span data-field="&#104;o_ten">x</span></p>')
        );
    }

    public function test_clean_is_idempotent(): void
    {
        foreach ([
            '<p>a<script>x</script><b onclick="1">b</b></p>',
            '<p><span data-field="company_name">x</span><span data-sensitive="zzz">s</span></p>',
            '<table><tr><td colspan="2" style="width:50%;color:red">x</td></tr></table>',
            '<p>a</p><svg><style>*{}</style></svg><xmp><b>x</b></xmp>',
            '<p data-if="phu_cap_chuc_vu">a</p><p>&lt;b&gt; &amp; Việt</p>',
        ] as $payload) {
            $once = $this->clean($payload);
            $this->assertSame($once, $this->clean($once), $payload);
        }
    }

    public function test_text_and_background_colors_are_kept_only_as_safe_hex(): void
    {
        $sanitizer = new \App\Services\Hr\ContractHtmlSanitizer;
        $out = $sanitizer->clean('<p style="color:#F00;background-color:rgb(255, 245, 157)">a</p><p style="color:red">b</p><p style="color:url(javascript:x)">c</p><p style="background-color:transparent">d</p>');
        $this->assertStringContainsString('<p style="color:#ff0000;background-color:#fff59d">a</p>', $out);
        $this->assertStringContainsString('<p>b</p>', $out);
        $this->assertStringContainsString('<p>c</p>', $out);
        $this->assertStringContainsString('<p style="background-color:transparent">d</p>', $out);
    }

    public function test_word_export_keeps_text_color_and_highlight(): void
    {
        $xml = app(\App\Services\Hr\ContractHtmlToDocx::class)->body('<p><span style="color:#c00000;background-color:#fff59d;font-size:14pt">Màu</span></p>');
        $this->assertStringContainsString('<w:color w:val="C00000"/>', $xml);
        $this->assertStringContainsString('<w:shd w:val="clear" w:color="auto" w:fill="FFF59D"/>', $xml);
        $this->assertStringContainsString('<w:sz w:val="28"/>', $xml);
    }

    public function test_font_family_is_limited_to_the_allowed_list_and_exported_to_word(): void
    {
        $sanitizer = new \App\Services\Hr\ContractHtmlSanitizer;
        $out = $sanitizer->clean('<p><span style="font-family:&quot;times new roman&quot;, serif">a</span><span style="font-family:Comic Sans MS">b</span><span style="font-family:expression(alert(1))">c</span></p>');
        $this->assertStringContainsString('<span style="font-family:Times New Roman">a</span>', $out);
        $this->assertStringContainsString('<span>b</span>', $out);
        $this->assertStringContainsString('<span>c</span>', $out);

        $xml = app(\App\Services\Hr\ContractHtmlToDocx::class)->body('<p><span style="font-family:Arial;font-size:12pt">Chữ</span></p>');
        $this->assertStringContainsString('<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/>', $xml);
        $this->assertLessThan(strpos($xml, '<w:sz '), strpos($xml, '<w:rFonts'), 'rFonts phải đứng trước sz theo schema');
    }
}
