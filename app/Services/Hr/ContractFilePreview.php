<?php

namespace App\Services\Hr;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use RuntimeException;
use ZipArchive;

class ContractFilePreview
{
    private const MAX_ARCHIVE_BYTES = 40 * 1024 * 1024;
    private const MAX_ROWS = 200;
    private const MAX_COLUMNS = 30;

    public function render(string $path, string $extension): array
    {
        if (in_array($extension, ['docx', 'xlsx'], true)) {
            $this->checkArchive($path);
        }

        return match ($extension) {
            'docx' => ['kind' => 'document', 'paragraphs' => $this->document($path)],
            'xlsx', 'xls' => ['kind' => 'spreadsheet', 'sheets' => $this->spreadsheet($path, $extension)],
            default => throw new RuntimeException('Định dạng không được hỗ trợ.'),
        };
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Không đọc được tệp.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $total += $entry['size'] ?? 0;
                if ($total > self::MAX_ARCHIVE_BYTES || $zip->numFiles > 2000) {
                    throw new RuntimeException('Tệp quá lớn để xem trước.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function document(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Không đọc được tài liệu.');
        }
        try {
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        if ($xml === false || strlen($xml) > 10 * 1024 * 1024 || str_contains($xml, '<!DOCTYPE')) {
            throw new RuntimeException('Không đọc được nội dung tài liệu.');
        }
        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Tài liệu không hợp lệ.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = [];
        foreach ($xpath->query('//w:body//w:p') as $paragraph) {
            $text = '';
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) {
                $text .= match ($node->localName) { 'tab' => "\t", 'br' => "\n", default => $node->textContent };
            }
            $paragraphs[] = $text;
            if (count($paragraphs) >= 3000) {
                break;
            }
        }

        return $paragraphs;
    }

    private function spreadsheet(string $path, string $extension): array
    {
        $reader = IOFactory::createReader($extension === 'xlsx' ? 'Xlsx' : 'Xls');
        $reader->setReadDataOnly(false);
        $reader->setReadFilter(new class implements IReadFilter {
            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $row <= 200 && Coordinate::columnIndexFromString($columnAddress) <= 30;
            }
        });
        $names = $reader->listWorksheetNames($path);
        $reader->setLoadSheetsOnly(array_slice($names, 0, 10));
        $book = $reader->load($path);
        $sheets = [];
        try {
            foreach ($book->getWorksheetIterator() as $sheet) {
                $rows = [];
                $maxRow = min(self::MAX_ROWS, $sheet->getHighestDataRow());
                $maxColumn = min(self::MAX_COLUMNS, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));
                for ($row = 1; $row <= $maxRow; $row++) {
                    $cells = [];
                    for ($column = 1; $column <= $maxColumn; $column++) {
                        $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column).$row);
                        $value = $cell->getValue();
                        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                            $value = $cell->getOldCalculatedValue() ?? $value;
                        }
                        if (is_int($value) || is_float($value)) {
                            try {
                                $value = NumberFormat::toFormattedString($value, $cell->getStyle()->getNumberFormat()->getFormatCode());
                            } catch (\Throwable) {
                                // Keep the original value if the number format is invalid.
                            }
                        }
                        $cells[] = is_scalar($value) ? (string) $value : ($value instanceof \Stringable ? (string) $value : '');
                    }
                    $rows[] = $cells;
                }
                $sheets[] = ['name' => $sheet->getTitle(), 'rows' => $rows, 'columns' => array_map(fn ($column) => Coordinate::stringFromColumnIndex($column), range(1, $maxColumn))];
            }
        } finally {
            $book->disconnectWorksheets();
        }

        return $sheets;
    }
}

