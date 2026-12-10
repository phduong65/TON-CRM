<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayrollParameterRequest;
use App\Models\PayrollParameter;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\ParameterSchema;
use App\Services\Hr\Payroll\PayrollParameterService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PayrollParametersController extends Controller
{
    public function __construct(private readonly PayrollParameterService $service, private readonly ParameterSchema $schema) {}

    private function back(?PayrollParameter $parameter = null, array $extra = [])
    {
        // Người chỉ có quyền bảo hiểm (không xem được Thiết lập tính lương) quay về trang Thiết lập bảo hiểm.
        if (! request()->user()?->can('view-payroll-settings') && request()->user()?->can('view-insurance')) {
            return redirect()->route('insurance.settings.index', $parameter?->branch_id ? ['branch' => $parameter->branch_id] : []);
        }

        return redirect()->route('payroll-settings.index', ['tab' => 'parameters'] + ($parameter?->branch_id ? ['branch' => $parameter->branch_id] : []) + $extra);
    }

    public function store(PayrollParameterRequest $request)
    {
        $parameter = $this->service->createVersion($request->payload(), $request->user());
        $this->log($parameter, $request, 'created_payroll_parameter', ['value' => $parameter->value]);

        return $this->back($parameter)->with('success', 'Đã tạo phiên bản tham số "'.$this->schema->label($parameter->key).'". Phiên bản mới chưa được xác nhận.');
    }

    public function update(PayrollParameterRequest $request, PayrollParameter $parameter)
    {
        $before = $parameter->value;
        $wasVerified = $parameter->isVerified();
        $record = $this->service->update($parameter, $request->payload(), $request->user());
        $cleared = $wasVerified && ! $record->isVerified();
        if ($record->wasChanged()) {
            $this->log($record, $request, 'updated_payroll_parameter', ['old' => $before, 'new' => $record->value, 'verification_cleared' => $cleared]);
        }

        return $this->back($record)->with('success', 'Đã lưu tham số'.($cleared ? '; xác nhận trước đó đã bị xoá vì nội dung thay đổi.' : '.'));
    }

    public function destroy(Request $request, PayrollParameter $parameter, HrAccess $access)
    {
        $branchId = $parameter->branch_id ? (int) $parameter->branch_id : null;
        $user = $request->user();
        // Tham số insurance.*: quyền edit-insurance-settings cũng được xoá; tham số khác chỉ edit-payroll-settings.
        abort_unless($access->manages($user, $branchId, 'edit-payroll-settings')
            || ($this->schema->isInsurance($parameter->key) && $access->manages($user, $branchId, 'edit-insurance-settings')), 403);
        try {
            $record = $this->service->delete($parameter);
        } catch (ValidationException $e) {
            return $this->back($parameter)->with('error', collect($e->errors())->flatten()->first());
        }
        $this->log($record, $request, 'deleted_payroll_parameter', ['value' => $record->value]);

        return $this->back($record)->with('success', 'Đã xoá phiên bản tham số.');
    }

    public function verify(Request $request, PayrollParameter $parameter, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $parameter->branch_id ? (int) $parameter->branch_id : null, 'verify-payroll-parameters'), 403);
        if (! $request->boolean('confirm')) {
            return $this->back($parameter)->with('error', 'Hãy tick xác nhận đã đối chiếu căn cứ pháp lý trước khi xác nhận tham số.');
        }
        try {
            $changed = $this->service->verify($parameter, $request->user());
        } catch (ValidationException $e) {
            return $this->back($parameter)->with('error', collect($e->errors())->flatten()->first());
        }
        if ($changed) {
            $this->log($parameter->refresh(), $request, 'verified_payroll_parameter');
        }

        return $this->back($parameter)->with('success', $changed ? 'Đã xác nhận tham số.' : 'Tham số này đã được xác nhận trước đó.');
    }

    public function unverify(Request $request, PayrollParameter $parameter, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $parameter->branch_id ? (int) $parameter->branch_id : null, 'verify-payroll-parameters'), 403);
        if ($this->service->unverify($parameter)) {
            $this->log($parameter->refresh(), $request, 'unverified_payroll_parameter');
        }

        return $this->back($parameter)->with('success', 'Đã bỏ xác nhận tham số.');
    }

    private function log(PayrollParameter $parameter, Request $request, string $event, array $extra = []): void
    {
        activity()->useLog('payroll')->performedOn($parameter)->causedBy($request->user())
            ->withProperties(['key' => $parameter->key, 'branch_id' => $parameter->branch_id, 'effective_from' => $parameter->effective_from?->toDateString()] + $extra)->log($event);
    }
}
