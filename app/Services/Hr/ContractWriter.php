<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ContractWriter
{
    public function save(User $actor, EmployeeContract $contract, array $data, array $files = []): EmployeeContract
    {
        $upload = app(PrivateUpload::class);
        $paths = [];
        try {
            foreach ($files as $file) {
                $paths[] = ['file_path' => $upload->store($file, 'hr/contracts'), 'file_name' => $file->getClientOriginalName()];
            }

            return DB::transaction(function () use ($actor, $contract, $data, $paths) {
                if ($contract->exists) {
                    $contract = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
                    app(HrAccess::class)->employee($actor, $contract->employee);
                }
                $employee = Employee::lockForUpdate()->findOrFail($data['employee_id']);
                app(HrAccess::class)->employee($actor, $employee);
                $template = app(ContractTemplateService::class)->choose($actor, $employee, $data['type'], ! empty($data['template_id']) ? (int) $data['template_id'] : null);
                $contract->fill($data);
                $contract->base_salary ??= 0;
                $contract->performance_salary ??= 0;
                $contract->drafted_on ??= today();
                $contract->template_id = $template?->id;
                $contract->created_by ??= $actor->id;
                if (! $contract->file_path && $paths) {
                    $contract->file_path = $paths[0]['file_path'];
                    $contract->file_name = $paths[0]['file_name'];
                }
                app(ContractDocumentService::class)->refreshDocument($contract, $template, $actor);
                $contract->save();
                foreach ($paths as $path) {
                    $contract->files()->create($path + ['uploaded_by' => $actor->id]);
                }
                activity()->performedOn($contract)->causedBy($actor)->log('saved_employee_contract');

                return $contract;
            });
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                $upload->discard($path['file_path']);
            }
            throw $e;
        }
    }
}
