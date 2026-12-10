<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollLine;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Nhập hằng tháng từ Excel: KPI%, thưởng, tạm ứng, bồi thường theo mã nhân viên. Hai bước: xem trước (preview) rồi xác nhận (apply).
 * Ô nhập tay đi qua PayrollPeriodService nên có nhật ký và bị chặn khi kỳ không còn mở.
 */
class PayrollManualInputImport
{
    public const MAX_ROWS = 500;

    private const NOTE = 'Nhập từ file Excel';

    /** Cột -> mã khoản. */
    private const ITEM_COLUMNS = ['bonus' => 'other_bonus', 'advance' => 'advance', 'compensation' => 'compensation'];

    public function __construct(private readonly PayrollPeriodService $periods) {}

    /**
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function parse(PayrollPeriod $period, UploadedFile $file): array
    {
        abort_unless($period->isOpen(), 422, 'Chỉ nhập dữ liệu khi bảng lương đang mở.');
        $sheets = Excel::toArray(new class implements WithCustomValueBinder
        {
            public function bindValue(Cell $cell, $value): bool
            {
                $cell->setValueExplicit($value, DataType::TYPE_STRING);

                return true;
            }
        }, $file);
        $rows = $sheets[0] ?? [];
        $headers = array_map(fn ($v) => trim((string) $v, "\xEF\xBB\xBF \t\n\r"), array_shift($rows) ?? []);
        if (! in_array('employee_code', $headers, true)) {
            throw ValidationException::withMessages(['file' => 'Dùng file mẫu có cột employee_code.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Mỗi lần nhập tối đa '.self::MAX_ROWS.' dòng.']);
        }
        $lines = $period->lines()->get(['id', 'employee_id', 'employee_code'])->keyBy('employee_code');

        $ok = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            if (! array_filter($row, fn ($v) => $v !== null && $v !== '')) {
                continue;
            }
            $n = $index + 2;
            $data = array_combine($headers, array_pad(array_slice($row, 0, count($headers)), count($headers), null));
            $code = trim((string) ($data['employee_code'] ?? ''));
            $line = $lines->get($code);
            if (! $line) {
                $errors[] = "Dòng {$n}: mã nhân viên \"{$code}\" không có trong bảng lương này.";

                continue;
            }
            $entry = ['line_id' => $line->id, 'code' => $code];
            $bad = false;
            foreach (['kpi_pct', ...array_keys(self::ITEM_COLUMNS)] as $col) {
                $raw = trim((string) ($data[$col] ?? ''));
                if ($raw === '') {
                    continue;
                }
                $normalized = str_replace([' ', ','], ['', ''], $raw);
                $pattern = $col === 'kpi_pct' ? '/^\d+(\.\d{1,2})?$/' : '/^\d+$/';
                if (! preg_match($pattern, $normalized)) {
                    $errors[] = "Dòng {$n}: cột {$col} không hợp lệ.";
                    $bad = true;

                    break;
                }
                $entry[$col] = $normalized;
            }
            if (! $bad) {
                if (count($entry) === 2) {
                    $errors[] = "Dòng {$n}: không có giá trị nào để nhập.";
                } else {
                    $ok[] = $entry;
                }
            }
        }

        return ['rows' => $ok, 'errors' => $errors];
    }

    /** @param array<int, array<string, mixed>> $rows kết quả hợp lệ của parse() */
    public function apply(PayrollPeriod $period, array $rows, User $actor): int
    {
        abort_unless($period->isOpen(), 422, 'Chỉ nhập dữ liệu khi bảng lương đang mở.');

        return DB::transaction(function () use ($period, $rows, $actor) {
            $count = 0;
            foreach ($rows as $row) {
                $line = PayrollLine::query()->where('period_id', $period->id)->findOrFail($row['line_id']);
                if (isset($row['kpi_pct'])) {
                    $this->periods->overrideField($line, 'kpi_pct', $row['kpi_pct'], self::NOTE, $actor);
                }
                foreach (self::ITEM_COLUMNS as $col => $code) {
                    if (isset($row[$col])) {
                        $this->periods->overrideItem($line, $code, (int) $row[$col], self::NOTE, $actor);
                    }
                }
                $count++;
            }

            return $count;
        });
    }
}
