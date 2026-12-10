<?php

namespace Tests\Unit;

use App\Support\AnnouncementHtml;
use PHPUnit\Framework\TestCase;

class AnnouncementHtmlTest extends TestCase
{
    public function test_it_keeps_valid_style_span_heading_and_table(): void
    {
        $html = '<h2 style="text-align:center">Tiêu đề</h2><p><span style="color:#ff0000;font-weight:bold">Đỏ</span></p><table><tbody><tr><td colspan="2">Ô</td></tr></tbody></table>';

        $result = AnnouncementHtml::clean($html);

        $this->assertStringContainsString('<h2 style="text-align:center">', $result);
        $this->assertStringContainsString('<span style="color:#ff0000;font-weight:bold">Đỏ</span>', $result);
        $this->assertStringContainsString('<td colspan="2">Ô</td>', $result);
    }

    public function test_it_removes_dangerous_markup_and_styles(): void
    {
        $html = '<p onclick="x()" style="position:fixed;color:#000000">Chữ</p><script>alert(1)</script><iframe src="https://evil.test"></iframe><img src=x onerror=alert(1)>';

        $result = AnnouncementHtml::clean($html);

        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('<iframe', $result);
        $this->assertStringNotContainsString('onclick', $result);
        $this->assertStringNotContainsString('onerror', $result);
        $this->assertStringNotContainsString('position', $result);
        $this->assertStringContainsString('color:#000000', $result);
    }

    public function test_it_keeps_https_links_with_safe_attributes(): void
    {
        $result = AnnouncementHtml::clean('<a href="https://example.com/a?b=1" onclick="x()">Mở</a>');

        $this->assertStringContainsString('href="https://example.com/a?b=1"', $result);
        $this->assertStringContainsString('rel="noopener noreferrer"', $result);
        $this->assertStringContainsString('target="_blank"', $result);
        $this->assertStringNotContainsString('onclick', $result);
    }

    public function test_it_drops_javascript_links_but_keeps_text(): void
    {
        $result = AnnouncementHtml::clean('<p><a href="javascript:alert(1)">Bấm</a></p>');

        $this->assertStringNotContainsString('javascript', $result);
        $this->assertStringContainsString('Bấm', $result);
    }

    public function test_it_strips_contract_only_attributes(): void
    {
        $result = AnnouncementHtml::clean('<p contenteditable="true" data-if="x"><span data-field="employee.name" data-sensitive="1">Tên</span></p>');

        $this->assertStringNotContainsString('data-', $result);
        $this->assertStringNotContainsString('contenteditable', $result);
        $this->assertStringContainsString('Tên', $result);
    }

    public function test_legacy_simple_html_is_preserved(): void
    {
        $result = AnnouncementHtml::clean('<p><strong>Quan trọng</strong>: <em>đọc</em></p><ul><li>Một</li></ul>');

        $this->assertSame('<p><strong>Quan trọng</strong>: <em>đọc</em></p><ul><li>Một</li></ul>', $result);
    }
}
