<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssetHandoverRequest;
use App\Http\Requests\AssetReturnRequest;
use App\Models\Employee;
use App\Services\Hr\Assets\AssetHandoverService;

class AssetHandoversController extends Controller
{
    public function store(AssetHandoverRequest $request, AssetHandoverService $service)
    {
        $employee = Employee::findOrFail($request->integer('employee_id'));
        $document = $service->handover($request->user(), $employee, $request->validated('asset_ids'), $request->safe()->only(['issued_on', 'condition_out', 'note']));

        return redirect()->route('assets.index')->with('success', "Đã lập phiếu bàn giao {$document->doc_no}.")->with('asset_doc', $document->id);
    }

    public function return(AssetReturnRequest $request, AssetHandoverService $service)
    {
        $employee = Employee::withTrashed()->findOrFail($request->integer('employee_id'));
        $document = $service->return($request->user(), $employee, $request->validated('assignment_ids'), $request->safe()->only(['returned_on', 'condition_in', 'conditions', 'percentages', 'descriptions', 'photos', 'status_after', 'note']));

        return redirect()->route('assets.index', ['tab' => 'holders'])->with('success', "Đã lập phiếu thu hồi {$document->doc_no}.")->with('asset_doc', $document->id)->with('asset_print_after', $request->boolean('print_after'));
    }
}
