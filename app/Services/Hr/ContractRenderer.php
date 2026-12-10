<?php

namespace App\Services\Hr;

final class ContractRenderer
{
    public const PREVIEW = 'preview';

    public const PRINT = 'print';

    public const STORAGE = 'storage';

    public const BLANK = 'blank';

    private const DOTS = '……………………';

    private const DATE_DOTS = 'ngày …… tháng …… năm ……';

    public function __construct(private ContractHtmlSanitizer $sanitizer = new ContractHtmlSanitizer) {}

    /**
     * @param  array<string,?string>  $values  canonical key => value; null or '' means missing
     * @param  bool|null  $keepConditionals  giữ đoạn data-if dù giá trị trống; null = chỉ giữ ở chế độ BLANK
     */
    public function render(string $html, array $values, string $mode = self::PRINT, ?bool $keepConditionals = null): string
    {
        $keep = $keepConditionals ?? $mode === self::BLANK;
        $doc = $this->load($this->sanitizer->clean($html));
        $xp = new \DOMXPath($doc);
        $root = $doc->getElementById('cf-root');

        foreach (iterator_to_array($xp->query('//*[@data-if]', $root)) as $el) {
            $v = $values[$el->getAttribute('data-if')] ?? null;
            if (! $keep && $this->isEmpty($v)) {
                $el->parentNode?->removeChild($el);
            } else {
                $el->removeAttribute('data-if');
            }
        }
        foreach (iterator_to_array($xp->query('//span[@data-field]', $root)) as $span) {
            $key = $span->getAttribute('data-field');
            $value = $mode === self::BLANK ? null : ($values[$key] ?? null);
            $missing = $value === null || $value === '';
            $def = ContractFieldCatalog::get($key);
            $text = $missing ? (($def['empty'] ?? 'dots') === 'date_words' ? self::DATE_DOTS : self::DOTS) : (string) $value;
            $span->parentNode->replaceChild($this->build($doc, $text, $missing, (bool) ($def['sensitive'] ?? false), $mode, ContractFieldCatalog::resolve($key)), $span);
        }

        return $this->export($doc, $root);
    }

    /**
     * Điền giá trị mới cho các trường (key => text) trong văn bản đã lưu; rỗng = quay về dấu chấm.
     * Chỉ đổi nội dung bên trong thẻ trường, không động tới phần còn lại của văn bản.
     *
     * @param  array<string,string>  $values
     */
    public function fill(string $storedHtml, array $values): string
    {
        $doc = $this->load($this->sanitizer->clean($storedHtml));
        $xp = new \DOMXPath($doc);
        $root = $doc->getElementById('cf-root');
        foreach (iterator_to_array($xp->query('//span[@data-field]', $root)) as $span) {
            $key = $span->getAttribute('data-field');
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $value = trim((string) $values[$key]);
            $def = ContractFieldCatalog::get($key);
            while ($span->firstChild) {
                $span->removeChild($span->firstChild);
            }
            $text = $value === '' ? (($def['empty'] ?? 'dots') === 'date_words' ? self::DATE_DOTS : self::DOTS) : $value;
            foreach (explode("
", $text) as $i => $line) {
                if ($i > 0) {
                    $span->appendChild($doc->createElement('br'));
                }
                $span->appendChild($doc->createTextNode($line));
            }
            $value === '' ? $span->setAttribute('data-empty', '1') : $span->removeAttribute('data-empty');
        }

        return $this->export($doc, $root);
    }

    /**
     * Các trường đang có trong văn bản (đã che nếu cần): key, nhãn, giá trị hiện tại, còn thiếu hay không.
     *
     * @return list<array{key:string,label:string,group:string,value:string,missing:bool,multiline:bool}>
     */
    public function fields(string $storedHtml): array
    {
        $doc = $this->load($this->sanitizer->clean($storedHtml));
        $xp = new \DOMXPath($doc);
        $root = $doc->getElementById('cf-root');
        $out = [];
        foreach ($xp->query('//span[@data-field]', $root) as $span) {
            $key = $span->getAttribute('data-field');
            if (isset($out[$key]) || ! ContractFieldCatalog::has($key)) {
                continue;
            }
            $missing = $span->hasAttribute('data-empty');
            $value = '';
            foreach ($span->childNodes as $node) {
                $value .= $node instanceof \DOMElement && strtolower($node->tagName) === 'br' ? "
" : $node->textContent;
            }
            $def = ContractFieldCatalog::get($key);
            $out[$key] = ['key' => $key, 'label' => $def['label'], 'group' => $def['group'], 'value' => $missing ? '' : $value, 'missing' => $missing, 'multiline' => str_contains($value, "
") || $key === 'phu_cap'];
        }

        return array_values($out);
    }

    /** Hide sensitive fields of an already stored document unless the viewer may see them. */
    public function mask(string $storedHtml, bool $reveal): string
    {
        $storedHtml = $this->sanitizer->clean($storedHtml);
        if ($reveal) {
            return $storedHtml;
        }
        $doc = $this->load($storedHtml);
        $xp = new \DOMXPath($doc);
        $root = $doc->getElementById('cf-root');
        foreach (iterator_to_array($xp->query('//span[@data-sensitive]', $root)) as $span) {
            $span->parentNode->replaceChild($doc->createTextNode(self::DOTS), $span);
        }

        return $this->export($doc, $root);
    }

    private function build(\DOMDocument $doc, string $text, bool $missing, bool $sensitive, string $mode, ?string $key = null): \DOMNode
    {
        $wrap = null;
        if ($mode === self::PREVIEW) {
            $wrap = $doc->createElement('span');
            $wrap->setAttribute('class', $missing ? 'cf-missing' : 'cf-filled');
        } elseif ($mode === self::STORAGE && $key) {
            // Bản lưu cho từng hợp đồng giữ thẻ trường để về sau điền/sửa riêng từng trường mà không đụng nội dung mẫu.
            $wrap = $doc->createElement('span');
            $wrap->setAttribute('data-field', $key);
            if ($sensitive) {
                $wrap->setAttribute('data-sensitive', '1');
            }
            if ($missing) {
                $wrap->setAttribute('data-empty', '1');
            }
        }
        $target = $wrap ?? $doc->createDocumentFragment();
        foreach (explode("\n", $text) as $i => $line) {
            if ($i > 0) {
                $target->appendChild($doc->createElement('br'));
            }
            $target->appendChild($doc->createTextNode($line));
        }

        return $target;
    }

    private function isEmpty(?string $v): bool
    {
        if ($v === null || trim($v) === '') {
            return true;
        }
        $digits = str_replace(['.', ',', ' '], '', $v);

        return ctype_digit($digits) && (int) $digits === 0;
    }

    private function load(string $html): \DOMDocument
    {
        $html = mb_scrub($html, 'UTF-8');
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body><div id="cf-root">'.$html.'</div></body>', LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $doc;
    }

    private function export(\DOMDocument $doc, \DOMElement $root): string
    {
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }
}
