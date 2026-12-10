<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollParameter;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Tra cứu tham số theo luật. Ưu tiên phiên bản của chi nhánh (effective_from <= ngày, mới nhất),
 * nếu không có thì lấy bản toàn hệ thống; không có cả hai thì ném MissingPayrollParameter.
 */
class PayrollParameterResolver
{
    public function resolve(string $key, ?int $branchId, CarbonInterface|string|null $date = null): ResolvedParameter
    {
        return $this->resolveMany([$key], $branchId, $date)[$key];
    }

    /**
     * Tra nhiều khoá bằng đúng 1 query.
     *
     * @param  array<int, string>  $keys
     * @return array<string, ResolvedParameter>
     */
    public function resolveMany(array $keys, ?int $branchId, CarbonInterface|string|null $date = null): array
    {
        $on = $this->day($date);
        $found = $this->resolveAvailable($keys, $branchId, $on);

        $out = [];
        foreach ($keys as $key) {
            $row = $found[$key] ?? null;
            if (! $row) {
                throw new MissingPayrollParameter($key, $branchId, $on);
            }
            $out[$key] = $row;
        }

        return $out;
    }

    /**
     * Các tham số đang có hiệu lực tại ngày $date nhưng CHƯA được xác nhận (khoá thiếu thì bỏ qua).
     *
     * @return array<string, ResolvedParameter>
     */
    public function unverifiedFor(?int $branchId, CarbonInterface|string|null $date = null): array
    {
        $found = $this->resolveAvailable(array_keys(config('payroll.parameters', [])), $branchId, $this->day($date));

        return array_filter($found, fn (ResolvedParameter $p) => ! $p->verified);
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, ResolvedParameter>
     */
    public function resolveAvailable(array $keys, ?int $branchId, string $on): array
    {
        if ($keys === []) {
            return [];
        }
        $rows = PayrollParameter::query()->whereIn('key', $keys)
            ->whereIn('branch_key', array_values(array_unique([0, (int) $branchId])))
            ->where('effective_from', '<=', $on)
            ->orderByDesc('branch_key')->orderByDesc('effective_from')->get();

        $out = [];
        foreach ($rows as $row) {
            if (isset($out[$row->key])) {
                continue;
            }
            $out[$row->key] = new ResolvedParameter($row->key, $row->value, (int) $row->id, $row->isVerified(),
                $row->effective_from->toDateString(), $row->branch_id ? (int) $row->branch_id : null, (string) $row->legal_basis);
        }

        return $out;
    }

    /**
     * Tra nhiều khoá cho nhiều chi nhánh bằng đúng 1 query: mỗi chi nhánh ưu tiên bản của chính nó,
     * không có thì lấy bản toàn hệ thống. Khoá không có hiệu lực thì không xuất hiện.
     *
     * @param  array<int, string>  $keys
     * @param  array<int, int>  $branchIds
     * @return array<int, array<string, ResolvedParameter>> branchId => key => tham số
     */
    public function resolveManyForBranches(array $keys, array $branchIds, string $on): array
    {
        $branchIds = array_values(array_unique(array_map('intval', $branchIds)));
        if ($keys === [] || $branchIds === []) {
            return [];
        }
        $rows = PayrollParameter::query()->whereIn('key', $keys)
            ->whereIn('branch_key', array_values(array_unique([0, ...$branchIds])))
            ->where('effective_from', '<=', $on)
            ->orderByDesc('effective_from')->orderByDesc('id')->get();

        // Phiên bản mới nhất theo (branch_key, key).
        $latest = [];
        foreach ($rows as $row) {
            $latest[(int) $row->branch_key][$row->key] ??= $row;
        }

        $out = [];
        foreach ($branchIds as $branchId) {
            foreach ($keys as $key) {
                $row = $latest[$branchId][$key] ?? $latest[0][$key] ?? null;
                if ($row) {
                    $out[$branchId][$key] = new ResolvedParameter($row->key, $row->value, (int) $row->id, $row->isVerified(),
                        $row->effective_from->toDateString(), $row->branch_id ? (int) $row->branch_id : null, (string) $row->legal_basis);
                }
            }
        }

        return $out;
    }

    private function day(CarbonInterface|string|null $date): string
    {
        return ($date === null ? Carbon::today() : Carbon::parse($date))->toDateString();
    }
}
