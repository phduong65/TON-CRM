<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollComponent;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Danh mục khoản lương áp dụng cho một chi nhánh: khoản của chi nhánh đè khoản toàn hệ thống cùng code. */
class PayrollComponentCatalog
{
    /**
     * @return Collection<string, PayrollComponent> khoá theo code, sắp theo sort_order
     */
    public function forBranch(?int $branchId, bool $onlyActive = true): Collection
    {
        $rows = PayrollComponent::query()
            ->whereIn('branch_key', array_values(array_unique([0, (int) $branchId])))
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('id')->get();

        $byCode = [];
        foreach ($rows as $row) {
            // Hàng toàn hệ thống đi trước chỉ khi chưa có hàng của chi nhánh.
            if (! isset($byCode[$row->code]) || (int) $row->branch_key !== 0) {
                $byCode[$row->code] = $row;
            }
        }

        return collect($byCode)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
    }

    /** Khớp tên khoản trong hợp đồng (EmployeeContract::allowances) với khoản lương, bỏ qua dấu, hoa thường, dấu câu. */
    public function matchContractAllowance(string $name, ?int $branchId = null): ?PayrollComponent
    {
        return $this->matchIn($this->forBranch($branchId, false), $name);
    }

    /** Như matchContractAllowance nhưng khớp trong danh mục đã nạp sẵn (tránh query lặp khi xử lý nhiều dòng). */
    public function matchIn(Collection $components, string $name): ?PayrollComponent
    {
        $needle = $this->normalize($name);
        if ($needle === '') {
            return null;
        }
        foreach ($components as $component) {
            foreach ([$component->name, ...($component->contract_aliases ?? [])] as $candidate) {
                if ($this->normalize((string) $candidate) === $needle) {
                    return $component;
                }
            }
        }

        return null;
    }

    public function normalize(string $name): string
    {
        $ascii = Str::lower(Str::ascii($name));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', $ascii)));
    }
}
