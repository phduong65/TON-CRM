<?php

namespace App\Http\Controllers;

use App\Http\Requests\Insurance\InsuranceUnitSettingRequest;
use App\Models\Branch;
use App\Models\InsuranceUnitSetting;
use App\Models\PayrollParameter;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\ParameterSchema;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\PayrollParameterService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Thiết lập bảo hiểm: thông tin đơn vị theo chi nhánh và các tham số nhóm insurance.* (sửa qua route tham số của module lương). */
class InsuranceSettingsController extends Controller
{
    private const NO_STORE = 'no-store, private';

    public function index(Request $request, PayrollAccess $scope, ParameterSchema $schema, PayrollParameterResolver $resolver, PayrollParameterService $service, HrAccess $hr)
    {
        $user = $request->user();
        $branches = $scope->branches($user);
        $visibleIds = $scope->branchIds($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $date = $this->date($request->query('date'));
        $keys = collect($schema->all())->filter(fn ($def) => $def['group'] === 'insurance')->keys()->all();

        $versions = PayrollParameter::query()->with(['branch:id,name', 'verifier:id,name', 'creator:id,name'])->whereIn('key', $keys)
            ->whereIn('branch_key', $branchId !== null ? [0, $branchId] : ($visibleIds === null ? PayrollParameter::query()->select('branch_key')->distinct()->pluck('branch_key')->all() : array_merge([0], $visibleIds)))
            ->orderByDesc('effective_from')->get()->groupBy('key');

        return response()->view('insurance.settings', [
            'branches' => $branches, 'branchId' => $branchId, 'date' => $date, 'schema' => $schema, 'onlyGroup' => 'insurance',
            'manages' => fn (?int $branch, string $permission) => $hr->manages($user, $branch, $permission),
            'unverified' => array_filter($resolver->unverifiedFor($branchId, $date), fn ($p, $key) => str_starts_with($key, 'insurance.'), ARRAY_FILTER_USE_BOTH),
            'separateVerifier' => $service->requireSeparateVerifier(),
            'versions' => $versions, 'effective' => $resolver->resolveAvailable($keys, $branchId, $date), 'unknown' => collect(),
            'units' => InsuranceUnitSetting::query()->whereIn('branch_id', $branches->pluck('id'))->get()->keyBy('branch_id'),
            'canEditUnit' => fn (int $branch) => $hr->manages($user, $branch, 'edit-insurance-settings'),
        ])->header('Cache-Control', self::NO_STORE);
    }

    public function updateUnit(InsuranceUnitSettingRequest $request, Branch $branch)
    {
        $values = [
            'unit_code' => $request->filled('unit_code') ? trim((string) $request->input('unit_code')) : null,
            'agency_name' => $request->filled('agency_name') ? trim((string) $request->input('agency_name')) : null,
            'pay_in_lieu_mode' => (string) $request->input('pay_in_lieu_mode'),
            'payment_due_day' => $request->filled('payment_due_day') ? (int) $request->input('payment_due_day') : null,
            'note' => $request->filled('note') ? trim((string) $request->input('note')) : null,
        ];
        $old = InsuranceUnitSetting::query()->where('branch_id', $branch->id)->first()?->only(['unit_code', 'agency_name', 'pay_in_lieu_mode', 'payment_due_day']);
        // Hai người lưu lần đầu cùng lúc: bên thua dính khoá duy nhất branch_id thì thử lại một lần (lúc đó bản ghi đã có nên chỉ cập nhật).
        try {
            $setting = InsuranceUnitSetting::query()->updateOrCreate(['branch_id' => $branch->id], $values);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            $setting = InsuranceUnitSetting::query()->updateOrCreate(['branch_id' => $branch->id], $values);
        }
        activity()->useLog('insurance')->performedOn($setting)->causedBy($request->user())
            ->withProperties(['branch_id' => $branch->id, 'old' => $old, 'new' => $setting->only(['unit_code', 'agency_name', 'pay_in_lieu_mode', 'payment_due_day'])])->log('updated_insurance_unit');

        return redirect()->route('insurance.settings.index', ['branch' => $branch->id])->with('success', 'Đã lưu thông tin đơn vị tham gia BHXH.');
    }

    private function date(mixed $value): string
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value)->toDateString() : today()->toDateString();
        } catch (\Throwable) {
            return today()->toDateString();
        }
    }
}
