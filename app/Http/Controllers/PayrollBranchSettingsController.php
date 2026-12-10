<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayrollBranchSettingRequest;
use App\Models\Branch;
use App\Models\PayrollBranchSetting;
use App\Services\Hr\HrAccess;
use Illuminate\Support\Facades\DB;

class PayrollBranchSettingsController extends Controller
{
    public function update(PayrollBranchSettingRequest $request, Branch $branch, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $branch->id, 'edit-payroll-settings'), 403);
        $payload = $request->payload();

        DB::transaction(function () use ($request, $branch, $payload) {
            $setting = PayrollBranchSetting::lockForUpdate()->where('branch_id', $branch->id)->first() ?? new PayrollBranchSetting(['branch_id' => $branch->id]);
            $isNew = ! $setting->exists;
            $setting->fill($payload)->save();
            if ($isNew || $setting->wasChanged()) {
                activity()->useLog('payroll')->performedOn($setting)->causedBy($request->user())
                    ->withProperties(['branch_id' => $branch->id, 'changed' => $isNew ? ['created'] : array_keys($setting->getChanges())])->log($isNew ? 'created_payroll_branch_setting' : 'updated_payroll_branch_setting');
            }
        });

        return redirect()->route('payroll-settings.index', ['tab' => 'branches'])->with('success', "Đã lưu cài đặt tính lương của chi nhánh {$branch->name}.");
    }
}
