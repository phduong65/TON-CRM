<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\OrgChartService;

class TeamOverQuotaProvider extends AbstractProvider
{
    protected string $type = 'team_over_quota';

    protected string $label = 'Phòng ban vượt định biên';

    protected string $category = 'org';

    public function collect(HrInboxContext $ctx): iterable
    {
        $teams = app(OrgChartService::class)->overQuotaTeams($ctx->user)->load('branch:id,name');

        foreach ($teams as $t) {
            yield $this->task("over_quota:{$t->id}:{$ctx->today->format('Y-m')}", 'action', "{$t->name} vượt định biên",
                "{$t->active_count} nhân sự đang làm, định biên {$t->headcount_quota}.", 'Nhân sự đang làm > định biên', null, null,
                ['org-chart.index', ['branch_id' => $t->branch_id], 'Xem sơ đồ', 'view-org-chart'],
                $t->id, $t->name, $t->branch_id, $t->branch?->name);
        }
    }
}
