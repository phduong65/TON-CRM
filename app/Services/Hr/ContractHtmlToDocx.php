<?php

namespace App\Services\Hr;

/**
 * Chuyển HTML hợp đồng (đã lọc bởi ContractHtmlSanitizer) thành phần thân WordprocessingML:
 * giữ căn lề (trái/giữa/phải/đều), đậm/nghiêng/gạch chân, cỡ chữ, thụt lề, bảng (khối chữ ký), danh sách.
 * Không dùng thư viện ngoài; đầu ra chỉ chứa các phần tử w:p / w:tbl.
 */
final class ContractHtmlToDocx
{
    /** Bề rộng vùng chữ A4 (twips): 11906 - lề trái 1701 - lề phải 1134. */
    private const TEXT_WIDTH = 9071;

    private const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'table'];

    private const HEADING_SIZE = ['h1' => 32, 'h2' => 28, 'h3' => 26, 'h4' => 26];

    public function __construct(private ContractHtmlSanitizer $sanitizer = new ContractHtmlSanitizer) {}

    public function body(string $html): string
    {
        $html = $this->sanitizer->clean($html);
        if ($html === '') {
            return '<w:p/>';
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body><div id="cf-root">'.$html.'</div></body>', LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementById('cf-root');

        // w:body phải kết thúc bằng đoạn văn (Word từ chối file kết thúc bằng bảng).
        return $this->blocks($root, []).'<w:p/>';
    }

    /** @param array<string,mixed> $ctx jc, size, bold, italic, underline, ind kế thừa từ phần tử cha */
    private function blocks(\DOMNode $parent, array $ctx): string
    {
        $out = '';
        $inline = [];
        $flush = function () use (&$inline, &$out, $ctx) {
            if ($inline !== []) {
                $out .= $this->paragraph($inline, $ctx);
                $inline = [];
            }
        };
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                if (trim($node->textContent) !== '') {
                    $inline[] = $node;
                }

                continue;
            }
            if (! $node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if (! in_array($tag, self::BLOCKS, true)) {
                $inline[] = $node;

                continue;
            }
            $flush();
            $out .= match ($tag) {
                'table' => $this->table($node, $ctx),
                'ul', 'ol' => $this->listBlock($node, $ctx, 0),
                'div' => $this->hasBlockChild($node) ? $this->blocks($node, $this->inherit($node, $ctx)) : $this->paragraph([$node], $ctx, true),
                default => $this->paragraph([$node], $ctx, true),
            };
        }
        $flush();

        return $out;
    }

    private function hasBlockChild(\DOMElement $el): bool
    {
        foreach ($el->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array(strtolower($child->tagName), self::BLOCKS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<\DOMNode>  $nodes  nút inline, hoặc đúng một phần tử khối khi $isBlock
     * @param  array<string,mixed>  $ctx
     */
    private function paragraph(array $nodes, array $ctx, bool $isBlock = false, array $extraPPr = []): string
    {
        $state = $ctx;
        $children = $nodes;
        if ($isBlock) {
            $el = $nodes[0];
            $tag = strtolower($el->tagName);
            $state = $this->inherit($el, $ctx);
            if (isset(self::HEADING_SIZE[$tag])) {
                $state['bold'] = true;
                $state['size'] = $state['size'] ?? self::HEADING_SIZE[$tag];
            }
            $children = iterator_to_array($el->childNodes);
        }
        $runs = $this->runs($children, $state);
        $pPr = $this->pPr($state, $extraPPr);

        return '<w:p>'.($pPr !== '' ? '<w:pPr>'.$pPr.'</w:pPr>' : '').$runs.'</w:p>';
    }

    /** @param array<string,mixed> $state */
    private function pPr(array $state, array $extra = []): string
    {
        $xml = '';
        $jc = $state['jc'] ?? null;
        if ($jc) {
            $xml .= '<w:jc w:val="'.$jc.'"/>';
        }
        $left = ($state['indLeft'] ?? 0) + ($extra['left'] ?? 0);
        $first = $state['firstLine'] ?? 0;
        $hanging = $extra['hanging'] ?? 0;
        if ($left || $first || $hanging) {
            $xml .= '<w:ind w:left="'.(int) $left.'"'.($hanging ? ' w:hanging="'.(int) $hanging.'"' : ($first ? ' w:firstLine="'.(int) $first.'"' : '')).'/>';
        }
        if (isset($state['line'])) {
            $xml .= '<w:spacing w:line="'.(int) $state['line'].'" w:lineRule="auto" w:after="100"/>';
        }

        // Thứ tự phần tử trong w:pPr theo schema: spacing, ind, jc.
        return $this->orderPPr($xml);
    }

    private function orderPPr(string $xml): string
    {
        preg_match_all('/<w:(spacing|ind|jc)\b[^>]*\/>/', $xml, $m);
        $by = [];
        foreach ($m[0] as $i => $part) {
            $by[$m[1][$i]] = $part;
        }

        return ($by['spacing'] ?? '').($by['ind'] ?? '').($by['jc'] ?? '');
    }

    /**
     * @param  list<\DOMNode>  $nodes
     * @param  array<string,mixed>  $state
     */
    private function runs(array $nodes, array $state): string
    {
        $segments = [];
        $this->collect($nodes, $state, $segments);
        // Bỏ xuống dòng thừa ở cuối (HTML <p>…<br></p> chỉ hiện một dòng) và khoảng trắng đầu/cuối đoạn.
        while ($segments !== [] && end($segments)['br']) {
            array_pop($segments);
        }
        $first = true;
        $out = '';
        foreach ($segments as $i => $seg) {
            if ($seg['br']) {
                $out .= '<w:r><w:br/></w:r>';
                $first = true;

                continue;
            }
            $text = $seg['text'];
            if ($first) {
                $text = ltrim($text);
            }
            $next = $segments[$i + 1] ?? null;
            if ($next === null || $next['br']) {
                $text = rtrim($text);
            }
            if ($text === '') {
                continue;
            }
            $first = false;
            $out .= '<w:r>'.$this->rPr($seg['state']).'<w:t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r>';
        }

        return $out;
    }

    /**
     * @param  list<\DOMNode>  $nodes
     * @param  array<string,mixed>  $state
     * @param  list<array{br:bool,text:string,state:array<string,mixed>}>  $segments
     */
    private function collect(array $nodes, array $state, array &$segments): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof \DOMText) {
                $text = preg_replace('/[ \t\r\n\f]+/u', ' ', $node->textContent);
                if ($text !== '') {
                    $segments[] = ['br' => false, 'text' => $text, 'state' => $state];
                }

                continue;
            }
            if (! $node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if ($tag === 'br') {
                $segments[] = ['br' => true, 'text' => '', 'state' => $state];

                continue;
            }
            $inner = $state;
            if (in_array($tag, ['strong', 'b'], true)) {
                $inner['bold'] = true;
            } elseif (in_array($tag, ['em', 'i'], true)) {
                $inner['italic'] = true;
            } elseif ($tag === 'u') {
                $inner['underline'] = true;
            }
            $inner = $this->applyInlineStyle($node, $inner);
            $this->collect(iterator_to_array($node->childNodes), $inner, $segments);
        }
    }

    /** @param array<string,mixed> $state */
    private function rPr(array $state): string
    {
        $xml = '';
        if (! empty($state['font'])) {
            $f = htmlspecialchars($state['font'], ENT_XML1 | ENT_QUOTES);
            $xml .= '<w:rFonts w:ascii="'.$f.'" w:hAnsi="'.$f.'" w:cs="'.$f.'" w:eastAsia="'.$f.'"/>';
        }
        if (! empty($state['bold'])) {
            $xml .= '<w:b/><w:bCs/>';
        }
        if (! empty($state['italic'])) {
            $xml .= '<w:i/><w:iCs/>';
        }
        // Thứ tự phần tử trong w:rPr theo schema: rFonts, b, i, color, sz, u, shd.
        if (! empty($state['color'])) {
            $xml .= '<w:color w:val="'.$state['color'].'"/>';
        }
        if (! empty($state['size'])) {
            $xml .= '<w:sz w:val="'.(int) $state['size'].'"/><w:szCs w:val="'.(int) $state['size'].'"/>';
        }
        if (! empty($state['underline'])) {
            $xml .= '<w:u w:val="single"/>';
        }
        if (! empty($state['shade'])) {
            $xml .= '<w:shd w:val="clear" w:color="auto" w:fill="'.$state['shade'].'"/>';
        }

        return $xml !== '' ? '<w:rPr>'.$xml.'</w:rPr>' : '';
    }

    /** Kế thừa thuộc tính khối (căn lề, thụt lề, giãn dòng) và định dạng chữ từ style của phần tử. */
    private function inherit(\DOMElement $el, array $ctx): array
    {
        $state = $this->applyInlineStyle($el, $ctx);
        $style = $this->style($el);
        if (isset($style['text-align'])) {
            $state['jc'] = ['left' => 'left', 'center' => 'center', 'right' => 'right', 'justify' => 'both'][$style['text-align']] ?? null;
        }
        if (isset($style['margin-left']) && preg_match('/^([\d.]+)cm$/', $style['margin-left'], $m)) {
            $state['indLeft'] = (int) round((float) $m[1] * 567);
        }
        if (isset($style['text-indent']) && preg_match('/^([\d.]+)cm$/', $style['text-indent'], $m)) {
            $state['firstLine'] = (int) round((float) $m[1] * 567);
        }
        if (isset($style['line-height']) && is_numeric($style['line-height'])) {
            $state['line'] = (int) round((float) $style['line-height'] * 240);
        }

        return $state;
    }

    private function applyInlineStyle(\DOMElement $el, array $state): array
    {
        $style = $this->style($el);
        if (in_array($style['font-weight'] ?? '', ['bold', '700'], true)) {
            $state['bold'] = true;
        } elseif (in_array($style['font-weight'] ?? '', ['normal', '400'], true)) {
            $state['bold'] = false;
        }
        if (($style['font-style'] ?? '') === 'italic') {
            $state['italic'] = true;
        }
        if (($style['text-decoration'] ?? '') === 'underline') {
            $state['underline'] = true;
        }
        if (isset($style['color']) && preg_match('/^#([0-9a-f]{6})$/', $style['color'], $m)) {
            $state['color'] = strtoupper($m[1]);
        }
        if (isset($style['background-color'])) {
            $state['shade'] = preg_match('/^#([0-9a-f]{6})$/', $style['background-color'], $m) ? strtoupper($m[1]) : null;
        }
        if (isset($style['font-family']) && ($font = ContractHtmlSanitizer::fontFamily($style['font-family'])) !== '') {
            $state['font'] = $font;
        }
        if (isset($style['font-size']) && preg_match('/^([\d.]+)pt$/', $style['font-size'], $m)) {
            $state['size'] = (int) round((float) $m[1] * 2);
        }

        return $state;
    }

    /** @return array<string,string> */
    private function style(\DOMElement $el): array
    {
        $out = [];
        foreach (explode(';', $el->getAttribute('style')) as $decl) {
            if (str_contains($decl, ':')) {
                [$prop, $value] = array_map('trim', explode(':', $decl, 2));
                $out[strtolower($prop)] = strtolower($value);
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $ctx */
    private function listBlock(\DOMElement $list, array $ctx, int $depth): string
    {
        $ordered = strtolower($list->tagName) === 'ol';
        $n = 0;
        $out = '';
        foreach ($list->childNodes as $item) {
            if (! $item instanceof \DOMElement || strtolower($item->tagName) !== 'li') {
                continue;
            }
            $n++;
            $inlineNodes = [];
            $nested = '';
            foreach ($item->childNodes as $child) {
                if ($child instanceof \DOMElement && in_array(strtolower($child->tagName), ['ul', 'ol'], true)) {
                    $nested .= $this->listBlock($child, $ctx, $depth + 1);
                } else {
                    $inlineNodes[] = $child;
                }
            }
            $prefix = $ordered ? $n.'. ' : '• ';
            $state = $this->inherit($item, $ctx);
            $runs = $this->runs(array_merge([new \DOMText($prefix)], $inlineNodes), $state);
            $pPr = $this->pPr($state, ['left' => 567 * ($depth + 1), 'hanging' => 340]);
            $out .= '<w:p>'.($pPr !== '' ? '<w:pPr>'.$pPr.'</w:pPr>' : '').$runs.'</w:p>'.$nested;
        }

        return $out;
    }

    /** @param array<string,mixed> $ctx */
    private function table(\DOMElement $table, array $ctx): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof \DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                    $cells[] = $cell;
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }
        if ($rows === []) {
            return '';
        }
        $span = fn (\DOMElement $c) => max(1, (int) $c->getAttribute('colspan'));
        $columns = max(array_map(fn ($cells) => array_sum(array_map($span, $cells)), $rows));
        $widths = array_fill(0, $columns, (int) floor(self::TEXT_WIDTH / $columns));
        // Cột lấy theo % width của hàng đầu nếu mọi ô đều khai báo (không có colspan).
        $first = $rows[0];
        if (count($first) === $columns) {
            $pct = array_map(fn ($c) => preg_match('/^([\d.]+)%$/', $this->style($c)['width'] ?? '', $m) ? (float) $m[1] : null, $first);
            if (! in_array(null, $pct, true) && array_sum($pct) > 0) {
                $total = array_sum($pct);
                $widths = array_map(fn ($p) => (int) round(self::TEXT_WIDTH * $p / $total), $pct);
            }
        }
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="'.self::TEXT_WIDTH.'" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $xml .= '<w:gridCol w:w="'.$w.'"/>';
        }
        $xml .= '</w:tblGrid>';
        foreach ($rows as $cells) {
            $xml .= '<w:tr>';
            $col = 0;
            foreach ($cells as $cell) {
                $n = min($span($cell), $columns - $col);
                $width = array_sum(array_slice($widths, $col, $n));
                $col += $n;
                $state = $this->inherit($cell, $ctx);
                if (strtolower($cell->tagName) === 'th' && ! isset($state['bold'])) {
                    $state['bold'] = true;
                }
                $content = $this->blocks($cell, $state);
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="'.$width.'" w:type="dxa"/>'.($n > 1 ? '<w:gridSpan w:val="'.$n.'"/>' : '').'</w:tcPr>'.($content !== '' ? $content.(str_ends_with($content, '</w:tbl>') ? '<w:p/>' : '') : '<w:p/>').'</w:tc>';
            }
            $xml .= '</w:tr>';
        }

        return $xml.'</w:tbl>';
    }
}
