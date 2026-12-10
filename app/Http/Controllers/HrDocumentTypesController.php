<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrDocumentTypeRequest;
use App\Models\EmployeeDocumentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrDocumentTypesController extends Controller
{
    public function store(HrDocumentTypeRequest $request)
    {
        $data = $request->payload();
        DB::transaction(function () use ($data, $request) {
            // Mã trùng với bản đã xoá mềm: khôi phục bản đó thay vì vi phạm unique.
            $type = EmployeeDocumentType::onlyTrashed()->where('code', $data['code'])->lockForUpdate()->first();
            if ($type) {
                $type->restore();
                $type->update($data);
            } else {
                $type = EmployeeDocumentType::create($data);
            }
            activity()->performedOn($type)->causedBy($request->user())->withProperties(['code' => $type->code])->log('created_document_type');
        });

        return redirect()->route('hr-document-matrix.index', ['tab' => 'types'])->with('success', 'Đã thêm loại giấy tờ.');
    }

    public function update(HrDocumentTypeRequest $request, EmployeeDocumentType $documentType)
    {
        $data = $request->payload();
        DB::transaction(function () use ($data, $documentType, $request) {
            $type = EmployeeDocumentType::lockForUpdate()->findOrFail($documentType->id);
            $type->update($data);
            activity()->performedOn($type)->causedBy($request->user())->withProperties(['code' => $type->code])->log('updated_document_type');
        });

        return redirect()->route('hr-document-matrix.index', ['tab' => 'types'])->with('success', 'Đã cập nhật loại giấy tờ.');
    }

    public function destroy(Request $request, EmployeeDocumentType $documentType)
    {
        DB::transaction(function () use ($documentType, $request) {
            $type = EmployeeDocumentType::lockForUpdate()->findOrFail($documentType->id);
            $type->delete();
            activity()->performedOn($type)->causedBy($request->user())->withProperties(['code' => $type->code])->log('deleted_document_type');
        });

        return redirect()->route('hr-document-matrix.index', ['tab' => 'types'])->with('success', 'Đã xoá loại giấy tờ.');
    }
}
