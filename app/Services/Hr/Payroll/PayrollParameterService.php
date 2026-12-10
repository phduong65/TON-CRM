<?php

namespace App\Services\Hr\Payroll;

use App\Models\PayrollParameter;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tạo, sửa, xoá, xác nhận phiên bản tham số. Mọi thao tác đọc-sửa-ghi chạy trong transaction + lockForUpdate. */
class PayrollParameterService
{
    /** Người xác nhận phải khác người tạo và người sửa cuối (mặc định bật; tắt bằng Setting payroll.require_separate_verifier = 0). */
    public function requireSeparateVerifier(): bool
    {
        $value = Setting::getValue('payroll.require_separate_verifier', config('payroll.require_separate_verifier', true));

        return ! in_array(is_string($value) ? strtolower(trim($value)) : $value, ['0', 'false', 'off', 'no', 0, false], true);
    }

    /** @param array{key: string, branch_id: ?int, value: mixed, effective_from: string, legal_basis: string, note: ?string} $data */
    public function createVersion(array $data, User $actor): PayrollParameter
    {
        return DB::transaction(function () use ($data, $actor) {
            $this->assertFree($data['key'], $data['branch_id'] ?? null, $data['effective_from']);

            return PayrollParameter::create([
                'branch_id' => $data['branch_id'] ?? null, 'key' => $data['key'], 'value' => $data['value'],
                'effective_from' => $data['effective_from'], 'legal_basis' => $data['legal_basis'], 'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
            ]);
        });
    }

    /** @param array{value: mixed, effective_from: string, legal_basis: string, note: ?string} $data */
    public function update(PayrollParameter $parameter, array $data, User $actor): PayrollParameter
    {
        return DB::transaction(function () use ($parameter, $data, $actor) {
            $record = PayrollParameter::lockForUpdate()->findOrFail($parameter->id);
            $this->assertEditable($record, 'sửa');
            if ($record->effective_from->toDateString() !== $data['effective_from']) {
                $this->assertFree($record->key, $record->branch_id, $data['effective_from'], $record->id);
            }
            $record->fill(['value' => $data['value'], 'effective_from' => $data['effective_from'], 'legal_basis' => $data['legal_basis'], 'note' => $data['note'] ?? null]);
            if ($record->isDirty(['value', 'effective_from', 'legal_basis'])) {
                // Nội dung pháp lý đổi: xác nhận trước đó mất giá trị và người sửa cuối là actor.
                $record->fill(['verified_at' => null, 'verified_by' => null, 'updated_by' => $actor->id]);
            }
            if ($record->isDirty()) {
                $record->save();
            }

            return $record;
        });
    }

    public function delete(PayrollParameter $parameter): PayrollParameter
    {
        return DB::transaction(function () use ($parameter) {
            $record = PayrollParameter::lockForUpdate()->findOrFail($parameter->id);
            $this->assertEditable($record, 'xoá');
            if ($record->isVerified()) {
                throw ValidationException::withMessages(['parameter' => 'Phiên bản này đã được xác nhận nên không thể xoá. Hãy bỏ xác nhận trước (chỉ người có quyền xác nhận làm được).']);
            }
            $record->delete();

            return $record;
        });
    }

    /** @return bool true nếu vừa xác nhận, false nếu trước đó đã xác nhận (idempotent) */
    public function verify(PayrollParameter $parameter, User $actor): bool
    {
        return DB::transaction(function () use ($parameter, $actor) {
            $record = PayrollParameter::lockForUpdate()->findOrFail($parameter->id);
            if ($record->isVerified()) {
                return false;
            }
            if ($this->requireSeparateVerifier() && $this->isAuthor($record, $actor)) {
                throw ValidationException::withMessages(['verify' => 'Người xác nhận phải khác người đã nhập và người đã sửa gần nhất tham số này.']);
            }
            $record->update(['verified_at' => now(), 'verified_by' => $actor->id]);

            return true;
        });
    }

    /** @return bool true nếu vừa bỏ xác nhận */
    public function unverify(PayrollParameter $parameter): bool
    {
        return DB::transaction(function () use ($parameter) {
            $record = PayrollParameter::lockForUpdate()->findOrFail($parameter->id);
            if (! $record->isVerified()) {
                return false;
            }
            $record->update(['verified_at' => null, 'verified_by' => null]);

            return true;
        });
    }

    /** Người tạo hoặc người sửa nội dung gần nhất. */
    private function isAuthor(PayrollParameter $record, User $actor): bool
    {
        return ($record->created_by !== null && (int) $record->created_by === (int) $actor->id)
            || ($record->updated_by !== null && (int) $record->updated_by === (int) $actor->id);
    }

    private function assertEditable(PayrollParameter $record, string $verb): void
    {
        if ($record->isLocked()) {
            throw ValidationException::withMessages(['parameter' => "Phiên bản này đã được dùng cho kỳ lương đã chốt nên không thể {$verb}. Hãy tạo phiên bản mới có hiệu lực từ ngày khác."]);
        }
    }

    private function assertFree(string $key, ?int $branchId, string $effectiveFrom, ?int $ignoreId = null): void
    {
        $exists = PayrollParameter::query()->where('key', $key)->where('branch_key', (int) $branchId)->where('effective_from', $effectiveFrom)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->lockForUpdate()->exists();
        if ($exists) {
            throw ValidationException::withMessages(['effective_from' => 'Đã có một phiên bản của tham số này với cùng ngày hiệu lực. Hãy chọn ngày khác hoặc sửa phiên bản đó.']);
        }
    }
}
