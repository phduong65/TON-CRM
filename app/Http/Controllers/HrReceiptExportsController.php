<?php

namespace App\Http\Controllers;

use App\Exports\HrReceiptExport;
use App\Models\Announcement;
use App\Models\DocumentVersion;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class HrReceiptExportsController extends Controller
{
    public function document(Request $request, DocumentVersion $version, HrAccess $access)
    {
        abort_unless($version->document && $access->manages($request->user(), $version->document->branch_id, 'manage-documents'), 403);

        return $this->export($request, $version, 'document-v'.$version->id);
    }

    public function announcement(Request $request, Announcement $announcement, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $announcement->branch_id, 'manage-announcements'), 403);

        return $this->export($request, $announcement, 'announcement-'.$announcement->id);
    }

    private function export(Request $request, DocumentVersion|Announcement $subject, string $name)
    {
        $rows = $subject->recipients()->with('employee:id,code,name')->orderBy('id')->get()->map(fn ($row) => [
            $row->employee?->code ?? '', $row->employee?->name ?? 'Không còn hoạt động',
            $row->opened_at?->format('d/m/Y H:i') ?? '', $row->acknowledged_at?->format('d/m/Y H:i') ?? '',
        ]);
        activity()->performedOn($subject)->causedBy($request->user())->withProperties(['rows' => $rows->count()])->log('exported_hr_receipts');

        return Excel::download(new HrReceiptExport($rows), $name.'-receipts.xlsx');
    }
}
