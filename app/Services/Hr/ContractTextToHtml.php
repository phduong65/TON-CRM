<?php

namespace App\Services\Hr;

/**
 * Chuyển nội dung mẫu text cũ sang HTML của trình soạn:
 * mỗi dòng → <p>, dòng trống → <p><br></p>, {{key}} (kể cả bí danh tiếng Anh, không phân biệt hoa thường,
 * cho phép khoảng trắng trong ngoặc) → thẻ trường chuẩn; {{key}} không có trong danh mục giữ nguyên là chữ.
 * Kết quả đi qua ContractHtmlSanitizer::clean() không đổi.
 */
final class ContractTextToHtml
{
    private const TOKEN = '/\{\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}\}/u';

    public function convert(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8'));
        $html = '';
        foreach (explode("\n", $text) as $line) {
            $line = rtrim($line);
            $html .= $line === '' ? '<p><br></p>' : '<p>'.$this->line($line).'</p>';
        }

        return $html;
    }

    private function line(string $line): string
    {
        $html = '';
        $offset = 0;
        preg_match_all(self::TOKEN, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            [$whole, $position] = $match[0];
            $html .= $this->escape(substr($line, $offset, $position - $offset));
            $key = ContractFieldCatalog::resolve($match[1][0]);
            $html .= $key
                ? '<span data-field="'.$key.'" contenteditable="false">'.$this->escape(ContractFieldCatalog::get($key)['label']).'</span>'
                : $this->escape($whole);
            $offset = $position + strlen($whole);
        }

        return $html.$this->escape(substr($line, $offset));
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
