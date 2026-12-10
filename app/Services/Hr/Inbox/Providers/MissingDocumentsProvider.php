<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Employee;
use App\Services\Hr\DocumentComplianceService;
use App\Services\Hr\Inbox\HrInboxContext;

class MissingDocumentsProvider extends AbstractProvider
{
    protected string $type = 'missing_documents';

    protected string $label = 'Hồ sơ giấy tờ còn thiếu';

    protected string $category = 'profile';

    public function collect(HrInboxContext $ctx): iterable
    {
        $service = app(DocumentComplianceService::class);
        $types = $service->types()->where('is_required', true)->values();
        if ($types->isEmpty()) {
            return [];
        }
        $tasks = [];

        Employee::query()->with(self::PERSON_WITH)->whereIn('id', $ctx->employeeIds)->where('is_active', true)
            ->orderBy('id')->chunkById(500, function ($chunk) use ($service, $types, &$tasks) {
                foreach ($service->matrix($chunk->values(), $types) as $employeeId => $row) {
                    $missing = [];
                    foreach ($types as $type) {
                        if (in_array($row['cells'][$type->id] ?? null, [DocumentComplianceService::MISSING, DocumentComplianceService::EXPIRED], true)) {
                            $missing[$type->id] = $type->name;
                        }
                    }
                    if (! $missing) {
                        continue;
                    }
                    ksort($missing);
                    $e = $chunk->firstWhere('id', $employeeId);
                    $tasks[] = $this->task("missing_docs:{$employeeId}:".implode('-', array_keys($missing)), 'action',
                        'Hồ sơ giấy tờ chưa đủ', 'Thiếu hoặc hết hạn: '.implode(', ', $missing).'.',
                        count($missing).' loại giấy tờ bắt buộc chưa đạt', $e, null,
                        ['hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $employeeId], 'Mở hồ sơ giấy tờ', 'view-document-compliance']);
                }
            });

        return $tasks;
    }
}
