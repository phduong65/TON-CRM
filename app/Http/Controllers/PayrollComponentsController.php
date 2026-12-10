<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayrollComponentRequest;
use App\Models\PayrollComponent;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollComponentsController extends Controller
{
    public function store(PayrollComponentRequest $request, HrAccess $access)
    {
        $branchId = $request->branchId();
        abort_unless($access->manages($request->user(), $branchId, 'edit-payroll-settings'), 403);

        $component = PayrollComponent::create($request->payload() + ['branch_id' => $branchId, 'code' => $request->input('code'), 'created_by' => $request->user()->id]);
        $this->log($component, $request, 'created_payroll_component');

        return redirect()->route('payroll-settings.index', ['tab' => 'components'])->with('success', "Đã thêm khoản lương {$component->name}.");
    }

    public function update(PayrollComponentRequest $request, PayrollComponent $component, HrAccess $access)
    {
        DB::transaction(function () use ($request, $component, $access) {
            $record = PayrollComponent::lockForUpdate()->findOrFail($component->id);
            abort_unless($access->manages($request->user(), $record->branch_id ? (int) $record->branch_id : null, 'edit-payroll-settings'), 403);
            $record->update($request->payload());
            if ($record->wasChanged()) {
                $this->log($record, $request, 'updated_payroll_component', ['changed' => array_keys($record->getChanges())]);
            }
        });

        return redirect()->route('payroll-settings.index', ['tab' => 'components'])->with('success', 'Đã lưu khoản lương.');
    }

    public function destroy(Request $request, PayrollComponent $component, HrAccess $access)
    {
        DB::transaction(function () use ($request, $component, $access) {
            $record = PayrollComponent::lockForUpdate()->findOrFail($component->id);
            abort_unless($access->manages($request->user(), $record->branch_id ? (int) $record->branch_id : null, 'edit-payroll-settings'), 403);
            $record->delete();
            $this->log($record, $request, 'deleted_payroll_component');
        });

        return redirect()->route('payroll-settings.index', ['tab' => 'components'])->with('success', 'Đã xoá khoản lương.');
    }

    private function log(PayrollComponent $component, Request $request, string $event, array $extra = []): void
    {
        activity()->useLog('payroll')->performedOn($component)->causedBy($request->user())
            ->withProperties(['code' => $component->code, 'branch_id' => $component->branch_id] + $extra)->log($event);
    }
}
