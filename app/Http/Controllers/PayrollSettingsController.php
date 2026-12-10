<?php

namespace App\Http\Controllers;

use App\Models\PayrollBranchSetting;
use App\Models\PayrollComponent;
use App\Models\PayrollParameter;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\ParameterSchema;
use App\Services\Hr\Payroll\PayrollAccess;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\PayrollParameterService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PayrollSettingsController extends Controller
{
    public const TABS = ['components', 'parameters', 'branches'];

    public function index(Request $request, PayrollAccess $scope, ParameterSchema $schema, PayrollParameterResolver $resolver, PayrollParameterService $service, HrAccess $hr)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'components';
        $branches = $scope->branches($user);
        $branchId = $request->filled('branch') && $branches->contains('id', (int) $request->query('branch')) ? (int) $request->query('branch') : null;
        $date = $this->date($request->query('date'));
        $visibleIds = $scope->branchIds($user);

        $data = compact('tab', 'branches', 'branchId', 'date', 'schema');
        $data['manages'] = fn (?int $branch, string $permission) => $hr->manages($user, $branch, $permission);
        $data['unverified'] = $resolver->unverifiedFor($branchId, $date);
        $data['separateVerifier'] = $service->requireSeparateVerifier();

        if ($tab === 'components') {
            $data['components'] = PayrollComponent::query()->with('branch:id,name')
                ->when($branchId !== null, fn ($q) => $q->whereIn('branch_key', [0, $branchId]))
                ->when($branchId === null && $visibleIds !== null, fn ($q) => $q->whereIn('branch_key', array_merge([0], $visibleIds)))
                ->orderBy('branch_key')->orderBy('sort_order')->orderBy('id')->get();
        } elseif ($tab === 'parameters') {
            $versions = PayrollParameter::query()->with(['branch:id,name', 'verifier:id,name', 'creator:id,name'])
                ->whereIn('branch_key', $branchId !== null ? [0, $branchId] : ($visibleIds === null ? PayrollParameter::query()->select('branch_key')->distinct()->pluck('branch_key')->all() : array_merge([0], $visibleIds)))
                ->orderByDesc('effective_from')->get()->groupBy('key');
            $data['versions'] = $versions;
            $data['effective'] = $resolver->resolveAvailable(array_keys($schema->all()), $branchId, $date);
            $data['unknown'] = $versions->keys()->diff(array_keys($schema->all()));
        } else {
            $data['settings'] = PayrollBranchSetting::query()->whereIn('branch_id', $branches->pluck('id'))->get()->keyBy('branch_id');
        }

        return view('payroll-settings.index', $data);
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
