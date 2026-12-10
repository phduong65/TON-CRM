<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\PayrollParameter;
use App\Services\Hr\Inbox\HrInboxContext;

/**
 * Cảnh báo tham số tính lương đang (hoặc sắp) có hiệu lực mà chưa được kế toán/pháp chế xác nhận.
 * Chỉ người có quyền xem thiết lập tính lương mới thấy. Mô tả không chứa số tiền.
 */
class PayrollParametersUnverifiedProvider extends AbstractProvider
{
    protected string $type = 'payroll_params_unverified';

    protected string $label = 'Tham số lương chưa được xác nhận';

    protected string $category = 'payroll';

    protected array $params = ['days' => 30];

    protected array $rules = [
        'days' => ['label' => 'Báo trước khi tham số mới có hiệu lực (ngày)', 'rules' => 'integer|min:1|max:180'],
    ];

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payroll-settings')) {
            return;
        }
        $today = $ctx->today->toDateString();
        $until = $ctx->today->addDays((int) $ctx->param('days', 30))->toDateString();

        // Bản toàn hệ thống (branch_id null) chỉ hiện cho người có phạm vi mọi chi nhánh.
        $query = PayrollParameter::query()->with('branch:id,name')
            ->select(['id', 'key', 'branch_id', 'branch_key', 'effective_from', 'verified_at'])
            ->where('effective_from', '<=', $until);
        if ($ctx->branchIds !== null) {
            $query->whereIn('branch_id', $ctx->branchIds);
        }

        // Phiên bản "đang hiệu lực hôm nay" của mỗi (khoá, phạm vi) là bản mới nhất có effective_from <= hôm nay.
        $current = [];
        $rows = $query->orderBy('effective_from')->orderBy('id')->get();
        foreach ($rows as $row) {
            if ($row->effective_from->toDateString() <= $today) {
                $current[$row->key.'|'.$row->branch_key] = $row->id;
            }
        }

        foreach ($rows as $row) {
            $from = $row->effective_from->toDateString();
            $inEffect = $from <= $today && ($current[$row->key.'|'.$row->branch_key] ?? null) === $row->id;
            if ($row->verified_at !== null || (! $inEffect && $from <= $today)) {
                continue;
            }
            $label = config('payroll.parameters', [])[$row->key]['label'] ?? $row->key;
            $scope = $row->branch_id ? ($row->branch?->name ?? 'chi nhánh') : 'toàn hệ thống';
            $due = $this->day($from);
            $description = $from <= $today
                ? "Tham số đang được dùng để tính lương ({$scope}) nhưng chưa có người xác nhận căn cứ pháp lý."
                : "Tham số có hiệu lực từ {$due->format('d/m/Y')} ({$scope}) nhưng chưa có người xác nhận căn cứ pháp lý.";

            yield $this->task("payroll_params:{$row->id}", 'urgent', "Tham số \"{$label}\" chưa được xác nhận", $description,
                'Hiệu lực từ '.$due->format('d/m/Y'), null, $due,
                ['payroll-settings.index', ['tab' => 'parameters'] + ($row->branch_id ? ['branch' => $row->branch_id] : []), 'Xem tham số', 'view-payroll-settings'],
                null, null, $row->branch_id ? (int) $row->branch_id : null, $row->branch?->name);
        }
    }
}
