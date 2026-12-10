<?php

namespace App\Services\Hr;

/**
 * Cầu nối Đợt 1 (bỏ ở Đợt 2): chuyển HTML hợp đồng (đã điền) về text nhiều dòng để
 * document_content (text) và file .docx dạng dòng của ContractDocumentService vẫn dùng được.
 * Quy tắc: p/div/h1-4/table/ul/ol kết thúc bằng xuống dòng; br → xuống dòng; li → "1. " (ol) hoặc "- " (ul);
 * ô bảng cách nhau bằng tab, hết hàng xuống dòng; bỏ khoảng trắng cuối dòng; gộp ≥ 3 lần xuống dòng thành 2.
 */
final class ContractHtmlToText
{
    private const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'table', 'ul', 'ol'];

    public function __construct(private ContractHtmlSanitizer $sanitizer = new ContractHtmlSanitizer) {}

    public function convert(string $html): string
    {
        $html = $this->sanitizer->clean($html);
        if ($html === '') {
            return '';
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body><div id="cf-root">'.$html.'</div></body>', LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $lines = array_map('rtrim', explode("\n", $this->walk($doc->getElementById('cf-root'))));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)), "\n");
    }

    private function walk(\DOMNode $node): string
    {
        $out = '';
        $index = 0;
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= $child->data;

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'br') {
                $out .= "\n";

                continue;
            }
            $inner = $this->walk($child);
            if ($tag === 'li') {
                $index++;
                $out .= (strtolower($node->nodeName) === 'ol' ? $index.'. ' : '- ').rtrim($inner, "\n")."\n";
            } elseif ($tag === 'td' || $tag === 'th') {
                $out .= rtrim($inner, "\n")."\t";
            } elseif ($tag === 'tr') {
                $out .= rtrim($inner, "\t")."\n";
            } elseif (in_array($tag, self::BLOCKS, true)) {
                $out .= $inner;
                if (! str_ends_with($out, "\n")) {
                    $out .= "\n";
                }
            } else {
                $out .= $inner;
            }
        }

        return $out;
    }
}
