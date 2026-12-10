<?php

namespace Tests\Unit;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\OrgChartService;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrgChartServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private Branch $branch;

    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
        $this->branch = Branch::create(['name' => 'B1', 'code' => 'SB1', 'is_active' => true]);
    }

    private function team(string $code, ?Team $parent = null, int $quota = 0): Team
    {
        return Team::create(['branch_id' => $this->branch->id, 'name' => $code, 'code' => $code, 'is_active' => true,
            'parent_id' => $parent?->id, 'headcount_quota' => $quota]);
    }

    private function staffIn(Team $team, int $count, bool $active = true): void
    {
        for ($i = 0; $i < $count; $i++) {
            $n = ++$this->counter;
            Employee::create(['branch_id' => $this->branch->id, 'team_id' => $team->id, 'code' => 'SE'.$n, 'name' => 'Emp '.$n, 'is_active' => $active]);
        }
    }

    private function find(array $nodes, int $id): ?array
    {
        foreach ($nodes as $n) {
            if ($n['id'] === $id) {
                return $n;
            }
            if ($found = $this->find($n['children'], $id)) {
                return $found;
            }
        }

        return null;
    }

    public function test_total_active_accumulates_over_children_and_ignores_inactive(): void
    {
        $root = $this->team('R', null, 5);
        $child = $this->team('C', $root, 2);
        $this->staffIn($root, 2);
        $this->staffIn($child, 3);
        $this->staffIn($child, 4, false);

        $chart = app(OrgChartService::class)->build($this->hr);
        $r = $this->find($chart['branches'][0]['teams'], $root->id);
        $c = $this->find($chart['branches'][0]['teams'], $child->id);

        $this->assertSame(2, $r['direct_active']);
        $this->assertSame(5, $r['total_active']);
        $this->assertSame(3, $c['direct_active']);
        $this->assertTrue($c['is_over']);
        $this->assertFalse($r['is_over']);
        $this->assertSame(3, $r['vacancies']);
        $this->assertSame(0, $c['vacancies']);
        $this->assertSame(1, $chart['over_count']);
    }

    public function test_quota_zero_is_never_over(): void
    {
        $team = $this->team('Z', null, 0);
        $this->staffIn($team, 5);

        $node = $this->find(app(OrgChartService::class)->build($this->hr)['branches'][0]['teams'], $team->id);

        $this->assertFalse($node['is_over']);
        $this->assertSame(0, $node['vacancies']);
    }

    public function test_over_quota_teams_returns_only_over_ones(): void
    {
        $over = $this->team('O', null, 1);
        $ok = $this->team('K', null, 5);
        $none = $this->team('N', null, 0);
        $this->staffIn($over, 2);
        $this->staffIn($ok, 2);
        $this->staffIn($none, 9);

        $result = app(OrgChartService::class)->overQuotaTeams($this->hr);

        $this->assertSame([$over->id], $result->pluck('id')->all());
    }

    public function test_cycle_in_parent_chain_does_not_loop_forever(): void
    {
        $a = $this->team('CA');
        $b = $this->team('CB', $a);
        $a->update(['parent_id' => $b->id]); // vòng lặp cố tình (bỏ qua validate)

        $chart = app(OrgChartService::class)->build($this->hr);

        $this->assertNotNull($this->find($chart['branches'][0]['teams'], $a->id));
        $this->assertNotNull($this->find($chart['branches'][0]['teams'], $b->id));
    }

    public function test_team_with_deleted_parent_shows_at_root(): void
    {
        $parent = $this->team('P');
        $child = $this->team('PC', $parent);
        $parent->delete();

        $teams = app(OrgChartService::class)->build($this->hr)['branches'][0]['teams'];

        $this->assertSame([$child->id], array_column($teams, 'id'));
    }

    public function test_descendant_ids_returns_all_levels(): void
    {
        $a = $this->team('DA');
        $b = $this->team('DB', $a);
        $c = $this->team('DC', $b);

        $this->assertEqualsCanonicalizing([$b->id, $c->id], $a->descendantIds());
        $this->assertSame([], $c->descendantIds());
    }

    public function test_query_count_does_not_grow_with_employee_count(): void
    {
        $team = $this->team('Q', null, 100);
        $this->staffIn($team, 3);
        $service = app(OrgChartService::class);
        $service->build($this->hr); // khởi động nguội (cache quyền)

        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->build($this->hr);
        $small = count(DB::getQueryLog());

        $this->staffIn($team, 27);
        DB::flushQueryLog();
        $service->build($this->hr);
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($small + 2, $large);
    }

    public function test_quota_active_counts_only_teams_with_quota_and_aggregates_vacancies(): void
    {
        $withQuota = $this->team('Q1', null, 5);
        $noQuota = $this->team('Q0');
        $this->staffIn($withQuota, 2);
        $this->staffIn($noQuota, 4);

        $chart = app(OrgChartService::class)->build($this->hr);
        $this->assertSame(6, $chart['total_active']);
        $this->assertSame(2, $chart['total_quota_active']);
        $this->assertSame(5, $chart['total_quota']);
        $this->assertSame(3, $chart['total_vacancies']);
        $this->assertSame(2, $chart['total_teams']);
        $this->assertSame(2, $chart['no_leader_count']); // chưa team nào có người role quản lý
    }
}
