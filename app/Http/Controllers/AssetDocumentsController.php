<?php

namespace App\Http\Controllers;

use App\Models\AssetHandoverDocument;
use App\Models\AssetAssignment;
use App\Models\ContractCompanySetting;
use App\Services\Hr\Assets\AssetValuationService;
use App\Services\Hr\Assets\AssetAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AssetDocumentsController extends Controller
{
    public function photo(Request $request, AssetHandoverDocument $document, AssetAssignment $assignment, AssetAccess $access)
    {
        $access->employee($request->user(), $document->employee()->withTrashed()->first(), true);
        abort_unless($document->kind === 'return' && (int) $assignment->return_document_id === (int) $document->id && $assignment->return_photo_path, 404);
        abort_unless(Storage::disk('local')->exists($assignment->return_photo_path), 404);

        return Storage::disk('local')->response($assignment->return_photo_path, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function print(Request $request, AssetHandoverDocument $document, AssetAccess $access, AssetValuationService $valuation)
    {
        // withTrashed: phiếu của nhân viên đã xoá mềm vẫn in lại được (phạm vi chi nhánh vẫn áp dụng).
        $access->employee($request->user(), $document->employee()->withTrashed()->first(), true);
        $items = $document->assignments()->with(['asset.category'])->orderBy('id')->get();
        $company = ContractCompanySetting::where('branch_id', $document->branch_id)->first();
        $residuals = [];
        foreach ($items as $item) {
            $residuals[$item->id] = $valuation->residual($item->asset, $document->issued_on);
        }
        activity()->performedOn($document)->causedBy($request->user())->withProperties(['doc_no' => $document->doc_no])->log('printed_asset_document');

        return view('asset-documents.print', ['document' => $document->load('branch'), 'items' => $items, 'company' => $company, 'residuals' => $residuals]);
    }
}
