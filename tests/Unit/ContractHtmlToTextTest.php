<?php

namespace Tests\Unit;

use App\Services\Hr\ContractHtmlToText;
use App\Services\Hr\ContractRenderer;
use PHPUnit\Framework\TestCase;

class ContractHtmlToTextTest extends TestCase
{
    public function test_blocks_lists_tables_and_breaks_become_lines(): void
    {
        $html = '<h1>T</h1><p>A <strong>b</strong></p><p><br></p><p>C<br>D</p><ol><li>x</li><li>y</li></ol><ul><li>u</li></ul>'
            .'<table><tbody><tr><td>1</td><td>2</td></tr></tbody></table><div data-if="ho_ten"><p>E</p></div><p>F</p>';
        $this->assertSame("T\nA b\n\nC\nD\n1. x\n2. y\n- u\n1\t2\nE\nF", (new ContractHtmlToText)->convert($html));
    }

    public function test_empty_and_unsafe_input(): void
    {
        $this->assertSame('', (new ContractHtmlToText)->convert(''));
        $this->assertSame('a', (new ContractHtmlToText)->convert('<p>a<script>alert(1)</script></p>'));
    }

    public function test_rendered_document_becomes_plain_text_with_decoded_entities(): void
    {
        $rendered = (new ContractRenderer)->render('<p>A <span data-field="ho_ten">x</span> &amp; B</p><p data-if="phu_cap_chuc_vu">PC</p>', ['ho_ten' => 'Nguyễn A'], ContractRenderer::PRINT);
        $this->assertSame('A Nguyễn A & B', (new ContractHtmlToText)->convert($rendered));
    }
}
