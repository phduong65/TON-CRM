<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\Asset;
use App\Services\Hr\Inbox\HrInboxContext;

class AssetRenewalDueProvider extends AbstractProvider
{
    protected string $type = 'asset_renewal_due';

    protected string $label = 'Phần mềm, tài khoản sắp đến hạn gia hạn';

    protected string $category = 'asset';

    protected array $params = ['days' => 30];

    protected array $rules = [
        'days' => ['label' => 'Báo trước (ngày)', 'rules' => 'integer|min:1|max:180'],
    ];

    public function collect(HrInboxContext $ctx): iterable
    {
        $days = (int) $ctx->param('days', 30);
        $query = Asset::query()->with('branch:id,name')->where('type', 'digital')
            ->whereNotIn('status', ['disposed', 'lost'])->whereNotNull('renewal_date')
            ->where('renewal_date', '<=', $ctx->today->addDays($days)->toDateString());
        if ($ctx->branchIds !== null) {
            $query->whereIn('branch_id', $ctx->branchIds);
        }

        foreach ($query->orderBy('renewal_date')->get() as $asset) {
            $due = $this->day($asset->renewal_date);
            $left = (int) $ctx->today->diffInDays($due, false);
            $severity = $left < 0 ? 'urgent' : ($left <= 7 ? 'action' : 'watch');
            $description = $left < 0 ? 'Đã quá hạn gia hạn '.abs($left).' ngày.' : "Còn {$left} ngày đến hạn gia hạn.";
            yield $this->task("asset_renewal:{$asset->id}:{$due->toDateString()}", $severity, "{$asset->name} cần gia hạn",
                $description, 'Hạn gia hạn '.$due->format('d/m/Y'), null, $due,
                ['assets.index', ['tab' => 'list', 'search' => $asset->code], 'Xem tài sản', 'view-assets'],
                null, null, $asset->branch_id, $asset->branch?->name);
        }
    }
}
