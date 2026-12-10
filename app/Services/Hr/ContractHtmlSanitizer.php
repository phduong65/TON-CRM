<?php

namespace App\Services\Hr;

final class ContractHtmlSanitizer
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'colgroup', 'col'];

    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'head', 'title'];

    private const ATTRS = ['data-field', 'data-if', 'data-sensitive', 'data-empty', 'colspan', 'rowspan', 'style', 'contenteditable'];

    /** $announcement = true: dùng cho Truyền thông nội bộ — giữ liên kết http/https, bỏ mọi thuộc tính data và contenteditable của hợp đồng. */
    public function __construct(private readonly bool $announcement = false) {}

    public function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $html = mb_scrub($html, 'UTF-8');
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body><div id="cf-root">'.$html.'</div></body>', LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('cf-root');
        if (! $root) {
            return '';
        }
        $this->walk($root);
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction || $child instanceof \DOMCdataSection) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            $this->walk($child);
            if (! in_array($tag, self::TAGS, true) && ! ($this->announcement && $tag === 'a')) {
                $this->unwrap($child);

                continue;
            }
            if (! $this->cleanAttributes($child)) {
                $this->unwrap($child);
            }
        }
    }

    private function unwrap(\DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }

    /** Returns false when the element must be unwrapped (invalid field chip). */
    private function cleanAttributes(\DOMElement $el): bool
    {
        $href = null;
        if ($this->announcement) {
            if (strtolower($el->tagName) === 'a') {
                $href = trim($el->getAttribute('href'));
                if (! preg_match('~^https?://~i', $href) || ! filter_var($href, FILTER_VALIDATE_URL)) {
                    return false;
                }
            }
            foreach (['data-field', 'data-if', 'data-sensitive', 'data-empty', 'contenteditable'] as $name) {
                $el->removeAttribute($name);
            }
        }
        foreach (iterator_to_array($el->attributes) as $attr) {
            if (! in_array($attr->name, self::ATTRS, true)) {
                $el->removeAttributeNode($attr);
            }
        }
        if ($el->hasAttribute('data-field')) {
            $canonical = ContractFieldCatalog::resolve($el->getAttribute('data-field'));
            if (! $canonical || strtolower($el->tagName) !== 'span') {
                return false;
            }
            $el->setAttribute('data-field', $canonical);
            $el->setAttribute('contenteditable', 'false');
        } else {
            $el->removeAttribute('contenteditable');
        }
        if ($el->hasAttribute('data-sensitive')) {
            strtolower($el->tagName) === 'span' ? $el->setAttribute('data-sensitive', '1') : $el->removeAttribute('data-sensitive');
        }
        if ($el->hasAttribute('data-empty')) {
            strtolower($el->tagName) === 'span' && $el->hasAttribute('data-field') ? $el->setAttribute('data-empty', '1') : $el->removeAttribute('data-empty');
        }
        if ($el->hasAttribute('data-if')) {
            $canonical = ContractFieldCatalog::resolve($el->getAttribute('data-if'));
            $canonical ? $el->setAttribute('data-if', $canonical) : $el->removeAttribute('data-if');
        }
        if (! in_array(strtolower($el->tagName), ['td', 'th'], true)) {
            $el->removeAttribute('colspan');
            $el->removeAttribute('rowspan');
        } else {
            foreach (['colspan', 'rowspan'] as $a) {
                if ($el->hasAttribute($a)) {
                    $n = (int) $el->getAttribute($a);
                    $n >= 1 && $n <= 20 ? $el->setAttribute($a, (string) $n) : $el->removeAttribute($a);
                }
            }
        }
        if ($el->hasAttribute('style')) {
            $style = $this->cleanStyle($el->getAttribute('style'));
            $style === '' ? $el->removeAttribute('style') : $el->setAttribute('style', $style);
        }

        if ($href !== null) {
            $el->setAttribute('href', $href);
            $el->setAttribute('rel', 'noopener noreferrer');
            $el->setAttribute('target', '_blank');
        }

        return true;
    }

    private function cleanStyle(string $style): string
    {
        $keep = [];
        foreach (explode(';', $style) as $decl) {
            if (! str_contains($decl, ':')) {
                continue;
            }
            [$prop, $value] = array_map('trim', explode(':', $decl, 2));
            $prop = strtolower($prop);
            $value = in_array($prop, ['color', 'background-color'], true) ? $this->hexColor($value) : strtolower($value);
            if ($prop === 'font-family') {
                $value = self::fontFamily($value);
            }
            $ok = match ($prop) {
                'text-align' => in_array($value, ['left', 'center', 'right', 'justify'], true),
                'font-weight' => in_array($value, ['normal', 'bold', '400', '700'], true),
                'font-style' => in_array($value, ['normal', 'italic'], true),
                'text-decoration' => in_array($value, ['none', 'underline'], true),
                'color' => (bool) preg_match('/^#[0-9a-f]{6}$/', $value),
                'background-color' => (bool) preg_match('/^(#[0-9a-f]{6}|transparent)$/', $value),
                'font-family' => $value !== '',
                'font-size' => (bool) preg_match('/^(\d{1,2}(\.\d)?)pt$/', $value, $m) && (float) $m[1] >= 8 && (float) $m[1] <= 36,
                'line-height' => (bool) preg_match('/^\d(\.\d{1,2})?$/', $value) && (float) $value >= 1 && (float) $value <= 2.5,
                'margin-left', 'text-indent' => (bool) preg_match('/^\d(\.\d{1,2})?cm$/', $value) && (float) $value <= 6,
                'width' => (bool) preg_match('/^\d{1,3}(\.\d)?%$/', $value) && (float) $value <= 100,
                default => false,
            };
            if ($ok) {
                $keep[$prop] = $value;
            }
        }

        return implode(';', array_map(fn ($p, $v) => $p.':'.$v, array_keys($keep), $keep));
    }

    /** Font cho phép (khớp danh sách chọn ở thanh công cụ và font có sẵn trong Word). */
    public const FONT_FAMILIES = ['Times New Roman', 'Arial', 'Calibri', 'Cambria', 'Tahoma', 'Verdana'];

    /** Tên font đầu tiên trong danh sách CSS, khớp không phân biệt hoa thường với danh sách cho phép; ngoài danh sách → ''. */
    public static function fontFamily(string $value): string
    {
        $first = trim(explode(',', $value)[0], " 	

\"'");
        foreach (self::FONT_FAMILIES as $name) {
            if (strcasecmp($name, $first) === 0) {
                return $name;
            }
        }

        return '';
    }

    /** '#rgb' / 'rgb(r,g,b)' → '#rrggbb' (trình duyệt hay đổi hex thành rgb() khi ghi style); giá trị khác giữ nguyên. */
    private function hexColor(string $value): string
    {
        $v = strtolower(trim($value));
        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/', $v, $m)) {
            return sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $v, $m)) {
            return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];
        }

        return $v;
    }
}
