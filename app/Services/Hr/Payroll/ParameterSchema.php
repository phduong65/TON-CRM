<?php

namespace App\Services\Hr\Payroll;

use Illuminate\Validation\ValidationException;

/**
 * Đọc định nghĩa khoá trong config/payroll.php; chuẩn hoá và kiểm tra giá trị nhập từ form
 * thành dạng lưu trong DB; định dạng giá trị để hiển thị. Không chứa số pháp lý nào.
 */
class ParameterSchema
{
    public const TIME_RE = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return config('payroll.parameters', []);
    }

    /** @return array<string, string> */
    public function groups(): array
    {
        return config('payroll.groups', []);
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @return array<string, mixed> */
    public function definition(string $key): array
    {
        return $this->all()[$key] ?? throw new \InvalidArgumentException("Khoá tham số không tồn tại: {$key}");
    }

    public function label(string $key): string
    {
        return $this->all()[$key]['label'] ?? $key;
    }

    /** Khoá thuộc nhóm bảo hiểm (cho phép thêm quyền edit-insurance-settings). */
    public function isInsurance(string $key): bool
    {
        return str_starts_with($key, 'insurance.');
    }

    /**
     * Chuẩn hoá dữ liệu form về giá trị lưu DB.
     *
     * @param  array<string, mixed>  $input  gồm value | value_map | value_text tuỳ kiểu
     *
     * @throws ValidationException
     */
    public function normalize(string $key, array $input): mixed
    {
        $def = $this->definition($key);

        return match ($def['kind']) {
            'money' => $this->money($input['value'] ?? null, $def, 'value'),
            'int' => $this->integer($input['value'] ?? null, $def, 'value'),
            'percent' => $this->percent($input['value'] ?? null, $def, 'value'),
            'bool' => $this->boolean($input['value'] ?? null),
            'json_rates' => $this->rates((array) ($input['value_map'] ?? []), $def),
            'json_brackets' => $this->brackets((string) ($input['value_text'] ?? '')),
            'json_list' => $this->list((string) ($input['value_text'] ?? '')),
            default => throw new \InvalidArgumentException('Kiểu tham số không hỗ trợ: '.$def['kind']),
        };
    }

    /** Dạng văn bản ngắn để hiển thị trong bảng. */
    public function summary(string $key, mixed $value): string
    {
        $def = $this->all()[$key] ?? ['kind' => 'json_rates', 'item' => 'money'];
        $fmt = fn ($v) => $this->formatItem($v, $def['item'] ?? 'money');

        return match ($def['kind']) {
            'money' => number_format((int) $value, 0, ',', '.'),
            'int' => (string) (int) $value,
            'percent' => $this->trimPct((string) $value).'%',
            'bool' => $value ? 'Có' : 'Không',
            'json_rates' => collect((array) $value)->map(fn ($v, $k) => ($def['keys'][$k] ?? $k).': '.$fmt($v))->implode(' · '),
            'json_brackets' => collect((array) $value)->map(fn ($b) => ($b['to'] === null ? 'Trên mức trước' : 'Đến '.number_format((int) $b['to'], 0, ',', '.')).': '.$this->trimPct((string) $b['rate']).'%')->implode(' · '),
            'json_list' => $value ? implode(', ', (array) $value) : '(không có)',
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    /** Dạng chỉnh sửa được điền sẵn vào form. */
    public function toForm(string $key, mixed $value): array
    {
        $def = $this->definition($key);

        return match ($def['kind']) {
            'json_rates' => ['value_map' => (array) $value],
            'json_brackets' => ['value_text' => collect((array) $value)->map(fn ($b) => ($b['to'] === null ? '' : $b['to']).'|'.$b['rate'])->implode("\n")],
            'json_list' => ['value_text' => implode(', ', (array) $value)],
            'bool' => ['value' => $value ? '1' : '0'],
            default => ['value' => (string) $value],
        };
    }

    private function formatItem(mixed $v, string $item): string
    {
        return match ($item) {
            'money' => number_format((int) $v, 0, ',', '.'),
            'percent' => $this->trimPct((string) $v).'%',
            default => (string) $v,
        };
    }

    private function trimPct(string $v): string
    {
        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function money(mixed $raw, array $def, string $field): int
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            $raw = preg_match('/^\d{1,3}(\.\d{3})+$/', $raw) ? str_replace('.', '', $raw) : $raw;
        }
        if (! is_int($raw) && ! (is_string($raw) && preg_match('/^\d{1,12}$/', $raw))) {
            $this->fail($field, 'Giá trị phải là số tiền nguyên không âm (đồng).');
        }
        $value = (int) $raw;
        if ($value < ($def['min'] ?? 0)) {
            $this->fail($field, 'Số tiền không được nhỏ hơn '.number_format((int) ($def['min'] ?? 0), 0, ',', '.').'.');
        }
        if ($value > Money::MAX) {
            $this->fail($field, 'Số tiền vượt quá giới hạn cho phép.');
        }

        return $value;
    }

    private function integer(mixed $raw, array $def, string $field): int
    {
        $raw = is_string($raw) ? trim($raw) : $raw;
        if (! preg_match('/^\d{1,9}$/', (string) $raw)) {
            $this->fail($field, 'Giá trị phải là số nguyên không âm.');
        }
        $value = (int) $raw;
        if (isset($def['min']) && $value < $def['min']) {
            $this->fail($field, "Giá trị không được nhỏ hơn {$def['min']}.");
        }
        if (isset($def['max']) && $value > $def['max']) {
            $this->fail($field, "Giá trị không được lớn hơn {$def['max']}.");
        }

        return $value;
    }

    private function percent(mixed $raw, array $def, string $field): string
    {
        $text = str_replace(',', '.', trim((string) $raw));
        if (! preg_match('/^\d{1,4}(\.\d{1,4})?$/', $text)) {
            $this->fail($field, 'Giá trị phải là số phần trăm (tối đa 4 chữ số thập phân).');
        }
        [$whole, $fraction] = explode('.', $text.'.');
        $whole = ltrim($whole, '0') === '' ? '0' : ltrim($whole, '0');
        $fraction = rtrim($fraction, '0');
        $text = $whole.($fraction !== '' ? '.'.$fraction : '');
        $number = (float) $text;
        if ($number < ($def['min'] ?? 0) || $number > ($def['max'] ?? 100)) {
            $this->fail($field, 'Tỷ lệ phải nằm trong khoảng '.($def['min'] ?? 0).' đến '.($def['max'] ?? 100).'%.');
        }

        return $text;
    }

    private function boolean(mixed $raw): bool
    {
        if (! in_array((string) $raw, ['0', '1'], true) && ! is_bool($raw)) {
            $this->fail('value', 'Hãy chọn Có hoặc Không.');
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return array<string, int|string> */
    private function rates(array $map, array $def): array
    {
        $out = [];
        foreach ($def['keys'] as $k => $label) {
            $raw = $map[$k] ?? null;
            $field = "value_map.{$k}";
            if ($raw === null || trim((string) $raw) === '') {
                $this->fail($field, "Hãy nhập giá trị cho \"{$label}\".");
            }
            $out[$k] = match ($def['item']) {
                'money' => $this->money($raw, $def, $field),
                'percent' => $this->percent($raw, $def + ['max' => 100], $field),
                'time' => preg_match(self::TIME_RE, trim((string) $raw)) ? trim((string) $raw) : $this->fail($field, "\"{$label}\" phải có dạng HH:MM."),
                default => $this->fail($field, 'Kiểu giá trị không hỗ trợ.'),
            };
        }
        if (array_diff(array_keys($map), array_keys($def['keys']))) {
            $this->fail('value_map', 'Có khoá không hợp lệ.');
        }

        return $out;
    }

    /** @return array<int, array{to: int|null, rate: string}> */
    private function brackets(string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn ($l) => $l !== ''));
        if (! $lines) {
            $this->fail('value_text', 'Hãy nhập ít nhất một bậc thuế.');
        }
        $out = [];
        $previous = 0;
        foreach ($lines as $i => $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) !== 2) {
                $this->fail('value_text', 'Dòng '.($i + 1).' phải có dạng "mức trần | thuế suất %".');
            }
            $isLast = $i === count($lines) - 1;
            $to = null;
            if (in_array($parts[0], ['', '-', '*', '∞'], true)) {
                if (! $isLast) {
                    $this->fail('value_text', 'Chỉ bậc cuối được để trống mức trần.');
                }
            } else {
                if ($isLast) {
                    $this->fail('value_text', 'Bậc cuối phải để trống mức trần (không giới hạn).');
                }
                $to = $this->money($parts[0], ['min' => 1], 'value_text');
                if ($to <= $previous) {
                    $this->fail('value_text', 'Các mức trần phải tăng dần.');
                }
                $previous = $to;
            }
            $out[] = ['to' => $to, 'rate' => $this->percent($parts[1], ['min' => 0, 'max' => 100], 'value_text')];
        }

        return $out;
    }

    /** @return array<int, string> */
    private function list(string $text): array
    {
        $items = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text)), fn ($v) => $v !== '')));
        foreach ($items as $item) {
            if (! preg_match('/^[a-z0-9_]{1,50}$/', $item)) {
                $this->fail('value_text', "Mã \"{$item}\" không hợp lệ (chỉ chữ thường, số, gạch dưới).");
            }
        }

        return $items;
    }
}
