<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class HrInboxExport extends StringValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings
{
    /** @param  Collection<int, array{task: \App\Services\Hr\Inbox\HrTask, resolution: mixed}>  $items */
    public function __construct(private readonly Collection $items) {}

    public function collection(): Collection
    {
        return $this->items->map(fn (array $i) => [
            $i['task']->severityLabel(),
            $i['task']->title,
            $i['task']->employeeCode,
            $i['task']->employeeName,
            $i['task']->teamName,
            $i['task']->branchName,
            $i['task']->dueDate?->format('d/m/Y'),
            $i['task']->basis,
            $i['resolution'] ? 'Đã xử lý' : 'Chưa xử lý',
        ]);
    }

    public function headings(): array
    {
        return ['Mức độ', 'Việc cần xử lý', 'Mã nhân viên', 'Nhân viên', 'Phòng ban', 'Chi nhánh', 'Hạn', 'Căn cứ', 'Trạng thái'];
    }
}
