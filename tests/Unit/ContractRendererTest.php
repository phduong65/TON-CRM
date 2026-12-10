<?php

namespace Tests\Unit;

use App\Services\Hr\ContractHtmlSanitizer;
use App\Services\Hr\ContractRenderer as R;
use PHPUnit\Framework\TestCase;

class ContractRendererTest extends TestCase
{
    private const HTML = '<p>Công ty <span data-field="ten_cong_ty">T</span>, MST <span data-field="ma_so_thue">M</span></p>'
        .'<p data-if="phu_cap_chuc_vu">PC: <span data-field="phu_cap_chuc_vu">x</span></p>'
        .'<p>Ký <span data-field="ngay_ky_chu">d</span> <span data-field="so_cccd">c</span></p>';

    private function values(): array
    {
        return ['ten_cong_ty' => 'Đốm Sáng', 'ma_so_thue' => null, 'phu_cap_chuc_vu' => '0', 'so_cccd' => '001099000009'];
    }

    public function test_print_fills_values_dots_and_drops_empty_conditional_paragraph(): void
    {
        $this->assertSame(
            '<p>Công ty Đốm Sáng, MST ……………………</p><p>Ký ngày …… tháng …… năm …… 001099000009</p>',
            (new R)->render(self::HTML, $this->values(), R::PRINT)
        );
    }

    public function test_conditional_paragraph_is_kept_when_value_present(): void
    {
        $html = (new R)->render(self::HTML, ['phu_cap_chuc_vu' => '300.000'] + $this->values(), R::PRINT);
        $this->assertStringContainsString('<p>PC: 300.000</p>', $html);
        $this->assertStringNotContainsString('data-if', $html);
    }

    public function test_preview_marks_filled_and_missing(): void
    {
        $html = (new R)->render(self::HTML, $this->values(), R::PREVIEW);
        $this->assertStringContainsString('<span class="cf-filled">Đốm Sáng</span>', $html);
        $this->assertStringContainsString('<span class="cf-missing">……………………</span>', $html);
        $this->assertStringContainsString('<span class="cf-missing">ngày …… tháng …… năm ……</span>', $html);
    }

    public function test_storage_marks_sensitive_values_and_mask_hides_them(): void
    {
        $renderer = new R;
        $stored = $renderer->render(self::HTML, $this->values(), R::STORAGE);
        $this->assertStringContainsString('<span data-field="so_cccd" data-sensitive="1">001099000009</span>', $stored);
        // mask() now sanitises first, so compare against the cleaned form (clean is idempotent on STORAGE output).
        $this->assertSame((new ContractHtmlSanitizer)->clean($stored), $renderer->mask($stored, true));
        $masked = $renderer->mask($stored, false);
        $this->assertStringNotContainsString('001099000009', $masked);
        // Thẻ trường được giữ (để điền sau), riêng giá trị nhạy cảm bị thay bằng dấu chấm và bỏ thẻ.
        $this->assertSame('<p>Công ty <span data-field="ten_cong_ty" contenteditable="false">Đốm Sáng</span>, MST <span data-field="ma_so_thue" data-empty="1" contenteditable="false">……………………</span></p><p>Ký <span data-field="ngay_ky_chu" data-empty="1" contenteditable="false">ngày …… tháng …… năm ……</span> ……………………</p>', $masked);
    }

    public function test_blank_mode_dots_everything_and_keeps_conditional_paragraphs(): void
    {
        $this->assertSame(
            '<p>Công ty ……………………, MST ……………………</p><p>PC: ……………………</p><p>Ký ngày …… tháng …… năm …… ……………………</p>',
            (new R)->render(self::HTML, $this->values(), R::BLANK)
        );
    }

    public function test_multiline_value_becomes_br(): void
    {
        $this->assertSame('<p>A: 1<br>B: 2</p>', (new R)->render('<p><span data-field="phu_cap">x</span></p>', ['phu_cap' => "A: 1\nB: 2"], R::PRINT));
    }

    public function test_value_is_escaped_not_interpreted_as_html(): void
    {
        $html = (new R)->render('<p><span data-field="ho_ten">x</span></p>', ['ho_ten' => '<b>X</b><script>alert(1)</script>'], R::PRINT);
        $this->assertSame('<p>&lt;b&gt;X&lt;/b&gt;&lt;script&gt;alert(1)&lt;/script&gt;</p>', $html);
    }

    public function test_input_html_is_sanitised_before_rendering(): void
    {
        $html = (new R)->render('<p onclick="x()">a<script>alert(1)</script></p>', [], R::PRINT);
        $this->assertSame('<p>a</p>', $html);
    }

    public function test_legacy_alias_in_stored_template_still_fills(): void
    {
        $html = (new R)->render('<p><span data-field="employee_name">x</span></p>', ['ho_ten' => 'Ngô Văn Hiếu'], R::PRINT);
        $this->assertSame('<p>Ngô Văn Hiếu</p>', $html);
    }

    public function test_invalid_utf8_does_not_corrupt_following_text(): void
    {
        $html = (new R)->render('<p>CỘNG HÒA</p><p>xÃ</p><p>Việt Nam</p>', [], R::PRINT);
        $this->assertStringContainsString('<p>Việt Nam</p>', $html);
    }

    public function test_mask_sanitises_even_when_revealing(): void
    {
        $r = new R;
        foreach ([true, false] as $reveal) {
            $out = $r->mask('<p><img src=x onerror=alert(1)>a<script>1</script></p>', $reveal);
            $this->assertStringNotContainsString('onerror', $out);
            $this->assertStringNotContainsString('<script', $out);
            $this->assertSame('<p>a</p>', $out);
        }
    }

    public function test_keep_conditionals_flag_keeps_empty_conditional_paragraph_in_preview(): void
    {
        $html = (new R)->render(self::HTML, $this->values(), R::PREVIEW, true);
        $this->assertStringContainsString('<p>PC: <span class="cf-filled">0</span></p>', $html);
        $this->assertStringContainsString('<span class="cf-filled">Đốm Sáng</span>', $html);
        $this->assertStringNotContainsString('data-if', $html);
        $this->assertStringNotContainsString('PC:', (new R)->render(self::HTML, $this->values(), R::PREVIEW));
        $this->assertStringNotContainsString('PC:', (new R)->render(self::HTML, $this->values(), R::BLANK, false));
    }
}
