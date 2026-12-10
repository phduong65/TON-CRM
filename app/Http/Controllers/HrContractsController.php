<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeContractsExport;
use App\Http\Requests\ContractFilesRequest;
use App\Http\Requests\ContractImportRequest;
use App\Http\Requests\HrContractRequest;
use App\Http\Requests\TerminateContractRequest;
use App\Models\EmployeeContract;
use App\Models\EmployeeContractFile;
use App\Services\Hr\ContractDocumentService;
use App\Services\Hr\ContractFieldCatalog;
use App\Services\Hr\ContractHtmlSanitizer;
use App\Services\Hr\ContractTemplateService;
use App\Services\Hr\ContractWriter;
use App\Services\Hr\HrAccess;
use App\Services\Hr\PrivateUpload;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class HrContractsController extends Controller
{
    private function query(Request $request)
    {
        $ids = app(HrAccess::class)->employees($request->user())->select('id');
        $query = EmployeeContract::whereIn('employee_id', $ids)->with(['employee.branch', 'files'])->orderByDesc('drafted_on')->orderByDesc('id');
        if ($request->filled('branch_id')) {
            $query->whereHas('employee', fn ($employee) => $employee->where('branch_id', $request->integer('branch_id')));
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->integer('employee_id'));
        }
        if ($request->filled('search')) {
            $search = '%'.mb_substr((string) $request->query('search'), 0, 100).'%';
            $query->where(fn ($q) => $q->where('number', 'like', $search)->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $search)->orWhere('code', 'like', $search)));
        }
        match ($request->query('status')) {
            'terminated' => $query->whereNotNull('terminated_on'),
            'expired' => $query->whereNull('terminated_on')->where('ends_on', '<', today()->toDateString()),
            'expiring' => $query->whereNull('terminated_on')->where('starts_on', '<=', today()->toDateString())->whereBetween('ends_on', [today()->toDateString(), today()->addDays(30)->toDateString()]),
            'scheduled' => $query->whereNull('terminated_on')->where('starts_on', '>', today()->toDateString()),
            'active' => $query->whereNull('terminated_on')->where('starts_on', '<=', today()->toDateString())->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()->toDateString())),
            default => null,
        };

        return $query;
    }

    public function index(Request $request, HrAccess $access, ContractTemplateService $library)
    {
        $employees = $access->employees($request->user())->with(['branch', 'team', 'position'])->orderBy('name')->get();
        $section = $request->query('section') === 'signed' ? 'signed' : 'register';
        $baseQuery = $this->query($request);
        $total = (clone $baseQuery)->count();
        $withFiles = (clone $baseQuery)->where(fn ($q) => $q->whereHas('files')->orWhereNotNull('file_path'))->count();
        $fileCount = EmployeeContractFile::whereIn('employee_contract_id', (clone $baseQuery)->reorder()->select('employee_contracts.id'))->count();
        $legacyFiles = (clone $baseQuery)->whereNotNull('file_path')->whereDoesntHave('files')->count();
        $summary = ['files' => $fileCount + $legacyFiles, 'signed' => $withFiles, 'missing' => $total - $withFiles];
        if ($section === 'signed') {
            match ($request->query('signed_status')) {
                'has' => $baseQuery->where(fn ($q) => $q->whereHas('files')->orWhereNotNull('file_path')),
                'missing' => $baseQuery->whereNull('file_path')->whereDoesntHave('files'),
                default => null,
            };
        }
        TableSort::apply($baseQuery, $request, [
            'number' => 'employee_contracts.number',
            'employee' => fn ($q, $dir) => $q->orderBy(\App\Models\Employee::query()->select('name')->whereColumn('employees.id', 'employee_contracts.employee_id')->limit(1), $dir),
            'type' => 'employee_contracts.type',
            'drafted_on' => 'employee_contracts.drafted_on',
            'signed_on' => 'employee_contracts.signed_on',
            'starts_on' => 'employee_contracts.starts_on',
            'ends_on' => 'employee_contracts.ends_on',
            'base_salary' => 'employee_contracts.base_salary',
        ]);
        $contracts = $baseQuery->paginate(15)->withQueryString();
        $templates = $library->visible($request->user())->orderBy('name')->get();
        $branches = $library->branches($request->user());

        return view('hr-contracts.index', compact('employees', 'contracts', 'templates', 'branches', 'section', 'summary'));
    }

    public function store(HrContractRequest $request, ContractWriter $writer)
    {
        $writer->save($request->user(), new EmployeeContract, $request->safe()->except(['file', 'files']),
            [...($request->hasFile('file') ? [$request->file('file')] : []), ...$request->file('files', [])]);

        return redirect()->route('hr-contracts.index')->with('success', 'Đã lập hợp đồng. Bạn có thể xem văn bản và tải Word.');
    }

    public function update(HrContractRequest $request, EmployeeContract $contract, ContractWriter $writer)
    {
        $writer->save($request->user(), $contract, $request->safe()->except(['file', 'files']),
            [...($request->hasFile('file') ? [$request->file('file')] : []), ...$request->file('files', [])]);

        return redirect()->route('hr-contracts.index')->with('success', 'Đã lưu thay đổi hợp đồng.');
    }

    public function terminate(TerminateContractRequest $request, EmployeeContract $contract, HrAccess $access)
    {
        DB::transaction(function () use ($request, $contract, $access) {
            $record = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
            $access->employee($request->user(), $record->employee);
            if ($record->terminated_on) {
                return;
            }
            $record->update($request->validated() + ['terminated_by' => $request->user()->id]);
            activity()->performedOn($record)->causedBy($request->user())->log('terminated_employee_contract');
        });

        return redirect()->route('hr-contracts.index')->with('success', 'Đã ghi nhận chấm dứt hợp đồng; giữ nguyên bản ký và lịch sử.');
    }

    public function addFiles(ContractFilesRequest $request, EmployeeContract $contract, HrAccess $access, PrivateUpload $upload)
    {
        $access->employee($request->user(), $contract->employee);
        $paths = [];
        try {
            foreach ($request->file('files') as $file) {
                $paths[] = ['file_path' => $upload->store($file, 'hr/contracts'), 'file_name' => $file->getClientOriginalName()];
            }
            DB::transaction(function () use ($request, $contract, $access, $paths) {
                $record = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
                $access->employee($request->user(), $record->employee);
                foreach ($paths as $path) {
                    $record->files()->create($path + ['uploaded_by' => $request->user()->id]);
                }
                if (! $record->file_path) {
                    $record->update($paths[0]);
                }
                activity()->performedOn($record)->causedBy($request->user())->log('uploaded_contract_files');
            });
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                $upload->discard($path['file_path']);
            }
            throw $e;
        }

        if ($request->expectsJson()) {
            $request->session()->flash('success', 'Đã lưu bản ký hợp đồng.');
            return response()->json(['message' => 'Đã lưu bản ký hợp đồng.', 'redirect' => route('hr-contracts.index', ['section' => 'signed'])]);
        }

        return redirect()->route('hr-contracts.index')->with('success', 'Đã lưu bản ký hợp đồng.');
    }

    public function download(Request $request, EmployeeContract $contract, HrAccess $access)
    {
        $access->employee($request->user(), $contract->employee);
        abort_unless($contract->file_path && Storage::disk('local')->exists($contract->file_path), 404);
        activity()->performedOn($contract)->causedBy($request->user())->log('downloaded_employee_contract');

        return Storage::disk('local')->download($contract->file_path, $contract->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function downloadFile(Request $request, EmployeeContractFile $file, HrAccess $access)
    {
        abort_unless($file->contract, 404);
        $access->employee($request->user(), $file->contract->employee);
        abort_unless(Storage::disk('local')->exists($file->file_path), 404);
        activity()->performedOn($file->contract)->causedBy($request->user())->log('downloaded_employee_contract');

        return Storage::disk('local')->download($file->file_path, $file->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function previewFile(Request $request, EmployeeContractFile $file, HrAccess $access)
    {
        abort_unless($file->contract, 404);
        $access->employee($request->user(), $file->contract->employee);

        return $this->previewSignedFile($file->file_path, $file->file_name, $file->contract, $request);
    }

    public function thumbnailFile(Request $request, EmployeeContractFile $file, HrAccess $access)
    {
        abort_unless($file->contract, 404);
        $access->employee($request->user(), $file->contract->employee);

        return $this->thumbnailResponse($file->file_path);
    }

    public function thumbnail(Request $request, EmployeeContract $contract, HrAccess $access)
    {
        $access->employee($request->user(), $contract->employee);
        abort_unless($contract->file_path, 404);

        return $this->thumbnailResponse($contract->file_path);
    }

    private function thumbnailResponse(string $path)
    {
        $thumbnail = app(\App\Services\Hr\ContractThumbnail::class)->make($path);
        abort_unless($thumbnail, 404);

        return Storage::disk('local')->response($thumbnail, null, ['Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    public function previewUpload(ContractFilesRequest $request, EmployeeContract $contract, HrAccess $access)
    {
        $access->employee($request->user(), $contract->employee);
        $file = $request->file('files')[0];
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension, ['docx', 'xlsx', 'xls'], true), 415);

        return $this->previewOfficeFile($file->getRealPath(), $file->getClientOriginalName(), $extension);
    }

    public function previewDraft(ContractFilesRequest $request)
    {
        $file = $request->file('files')[0];
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension, ['docx', 'xlsx', 'xls'], true), 415);

        return $this->previewOfficeFile($file->getRealPath(), $file->getClientOriginalName(), $extension);
    }

    public function preview(Request $request, EmployeeContract $contract, HrAccess $access)
    {
        $access->employee($request->user(), $contract->employee);
        abort_unless($contract->file_path, 404);

        return $this->previewSignedFile($contract->file_path, $contract->file_name, $contract, $request);
    }

    private function previewSignedFile(string $path, string $name, EmployeeContract $contract, Request $request)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($extension, ['docx', 'xlsx', 'xls'], true)) {
            activity()->performedOn($contract)->causedBy($request->user())->log('viewed_employee_contract_file');
            return $this->previewOfficeFile($disk->path($path), $name, $extension);
        }
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);
        activity()->performedOn($contract)->causedBy($request->user())->log('viewed_employee_contract_file');

        $csp = $mime === 'application/pdf' ? "default-src 'none'; frame-ancestors 'self'" : "default-src 'none'; sandbox; frame-ancestors 'self'";

        return $disk->response($path, $name, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => $csp, 'X-Frame-Options' => 'SAMEORIGIN'], 'inline');
    }

    private function previewOfficeFile(string $path, string $name, string $extension)
    {
        try {
            $preview = app(\App\Services\Hr\ContractFilePreview::class)->render($path, $extension);
        } catch (\Throwable $exception) {
            report($exception);

            return response('Không thể xem trước tệp này. Vui lòng tải tệp để mở.', 422, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        return response()->view('hr-contracts.preview-document', compact('preview', 'name'), 200, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox", 'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function document(Request $request, EmployeeContract $contract, HrAccess $access, ContractDocumentService $documents)
    {
        $access->employee($request->user(), $contract->employee);
        activity()->performedOn($contract)->causedBy($request->user())->log('downloaded_contract_document');

        return $documents->wordFromHtml($documents->documentView($contract, $request->user())['html'], $contract->number);
    }

    /** Nạp văn bản hợp đồng (HTML đúng thể thức) cho modal "Văn bản" — tải khi mở để trang danh sách không phải dựng 20+ văn bản. */
    public function documentHtml(Request $request, EmployeeContract $contract, HrAccess $access, ContractDocumentService $documents)
    {
        $access->employee($request->user(), $contract->employee);

        return $this->documentJson($request, $contract, $documents);
    }

    private function documentJson(Request $request, EmployeeContract $contract, ContractDocumentService $documents, array $extra = [])
    {
        $view = $documents->documentView($contract->refresh(), $request->user());
        $manage = $request->user()->can('manage-employee-contracts');

        return response()->json([
            'html' => $view['html'],
            'generated' => $view['generated'],
            'custom' => $view['custom'],
            'fields' => $view['fields'],
            'can_fill' => $manage && $view['fields'] !== [],
            'can_customize' => $manage && $view['editable'],
            'can_reset' => $manage && $view['editable'] && ($view['custom'] || ! $view['generated']),
        ] + $extra)->header('Cache-Control', 'private, no-store');
    }

    /** Điền thông tin cho các trường có sẵn trong văn bản — không thay đổi nội dung hợp đồng. */
    public function fillDocumentFields(Request $request, EmployeeContract $contract, HrAccess $access, ContractDocumentService $documents)
    {
        $access->employee($request->user(), $contract->employee);
        $data = $request->validate(['fields' => ['required', 'array', 'min:1', 'max:60'], 'fields.*' => ['nullable', 'string', 'max:1000']]);
        $values = [];
        foreach ($data['fields'] as $key => $value) {
            abort_unless(ContractFieldCatalog::has((string) $key), 422, 'Trường không hợp lệ.');
            $key = ContractFieldCatalog::resolve((string) $key);
            // Trường nhạy cảm chỉ người có quyền xem dữ liệu nhạy cảm mới được điền (cùng quy tắc với lúc lập hợp đồng).
            abort_if(ContractFieldCatalog::isSensitive($key) && ! $access->sensitive($request->user(), $contract->employee), 403);
            $values[$key] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) ($value ?? ''));
        }
        DB::transaction(function () use ($contract, $values, $request, $documents) {
            $locked = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
            $documents->fillFields($locked, $request->user(), $values);
            activity()->performedOn($locked)->causedBy($request->user())->withProperties(['fields' => array_keys($values)])->log('filled_contract_document_fields');
        });

        return $this->documentJson($request, $contract, $documents);
    }

    /** Lưu bản văn bản tuỳ chỉnh riêng cho hợp đồng này (HTML đã lọc). Không ảnh hưởng mẫu chung hay hợp đồng khác. */
    public function updateDocument(Request $request, EmployeeContract $contract, HrAccess $access, ContractHtmlSanitizer $sanitizer, ContractDocumentService $documents)
    {
        $access->employee($request->user(), $contract->employee);
        abort_unless($access->sensitive($request->user(), $contract->employee), 403);
        $data = $request->validate(['html' => ['required', 'string', 'max:400000']]);
        $html = $sanitizer->clean($data['html']);
        if (trim(preg_replace('/\s+/u', ' ', strip_tags($html))) === '') {
            return response()->json(['message' => 'Văn bản không được để trống.'], 422);
        }
        DB::transaction(function () use ($contract, $html, $request) {
            $locked = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
            $locked->document_content = $html;
            $locked->document_format = 'html';
            $locked->document_custom = true;
            $locked->save();
            activity()->performedOn($locked)->causedBy($request->user())->log('customized_contract_document');
        });

        return $this->documentJson($request, $contract, $documents);
    }

    /** Bỏ bản tuỳ chỉnh/đã điền và dựng lại văn bản từ mẫu hiện hành trong kho hợp đồng mẫu. */
    public function resetDocument(Request $request, EmployeeContract $contract, HrAccess $access, ContractDocumentService $documents)
    {
        $access->employee($request->user(), $contract->employee);
        abort_unless($access->sensitive($request->user(), $contract->employee), 403);
        DB::transaction(function () use ($contract, $request, $documents) {
            $locked = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
            $documents->resetToTemplate($locked, $request->user());
            activity()->performedOn($locked)->causedBy($request->user())->log('reset_contract_document');
        });

        return $this->documentJson($request, $contract, $documents);
    }

    public function export(Request $request)
    {
        $rows = $this->query($request)->get()->map(fn ($c) => [$c->number, $c->employee->code, $c->employee->name,
            $c->employee->branch?->name, $c->typeLabel(), $c->position_title, $c->department,
            $c->drafted_on?->format('d/m/Y'), $c->signed_on?->format('d/m/Y'), $c->starts_on->format('d/m/Y'), $c->ends_on?->format('d/m/Y') ?? 'Không thời hạn',
            (string) $c->base_salary, (string) $c->performance_salary, (string) $c->monthlyTotal(), (string) $c->insuranceSalary(), $c->statusLabel(), $c->terminated_on?->format('d/m/Y'), $c->files->count()]);
        activity()->causedBy($request->user())->withProperties(['rows' => $rows->count()])->log('exported_employee_contracts');

        return Excel::download(new EmployeeContractsExport($rows), 'so-hop-dong.xlsx');
    }

    public function importTemplate()
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['employee_code', 'number', 'type', 'drafted_on', 'signed_on', 'starts_on', 'ends_on', 'position_title', 'department', 'base_salary', 'performance_salary']);
            fclose($stream);
        }, 'mau-nhap-hop-dong.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(ContractImportRequest $request, ContractWriter $writer, HrAccess $access)
    {
        $sheets = Excel::toArray(new class implements WithCustomValueBinder
        {
            public function bindValue(Cell $cell, $value): bool
            {
                $cell->setValueExplicit($value, DataType::TYPE_STRING);

                return true;
            }
        }, $request->file('file'));
        $rows = $sheets[0] ?? [];
        $headers = array_map(fn ($value) => trim((string) $value, "\xEF\xBB\xBF \t\n\r"), array_shift($rows) ?? []);
        if (! in_array('employee_code', $headers) || ! in_array('number', $headers)) {
            throw ValidationException::withMessages(['file' => 'Dùng file mẫu có cột employee_code, number, type, starts_on.']);
        }
        if (count($rows) > 500) {
            throw ValidationException::withMessages(['file' => 'Mỗi lần nhập tối đa 500 hợp đồng.']);
        }
        $rules = (new HrContractRequest)->rules();
        $count = DB::transaction(function () use ($rows, $headers, $request, $writer, $access, $rules) {
            $count = 0;
            foreach ($rows as $index => $row) {
                if (! array_filter($row, fn ($v) => $v !== null && $v !== '')) {
                    continue;
                }
                $data = array_combine($headers, array_pad(array_slice($row, 0, count($headers)), count($headers), null));
                $employee = $access->employees($request->user())->where('code', $data['employee_code'] ?? '')->first();
                if (! $employee) {
                    throw ValidationException::withMessages(['file' => 'Dòng '.($index + 2).': nhân viên không thuộc phạm vi quản lý.']);
                }
                $data['employee_id'] = $employee->id;
                foreach (['drafted_on', 'signed_on', 'starts_on', 'ends_on'] as $field) {
                    if (isset($data[$field]) && is_numeric($data[$field])) {
                        $data[$field] = ExcelDate::excelToDateTimeObject((float) $data[$field])->format('Y-m-d');
                    }
                }
                $data = array_map(fn ($value) => $value === '' ? null : $value, $data);
                $validator = Validator::make($data, $rules);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['file' => 'Dòng '.($index + 2).': '.$validator->errors()->first()]);
                }
                $writer->save($request->user(), new EmployeeContract, $validator->validated());
                $count++;
            }
            if (! $count) {
                throw ValidationException::withMessages(['file' => 'File chưa có dòng dữ liệu.']);
            }

            return $count;
        });

        return redirect()->route('hr-contracts.index')->with('success', "Đã nhập {$count} hợp đồng.");
    }

    public function destroy(Request $request, EmployeeContract $contract, HrAccess $access)
    {
        DB::transaction(function () use ($contract, $request, $access) {
            $record = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
            $access->employee($request->user(), $record->employee);
            $record->delete();
            activity()->performedOn($record)->causedBy($request->user())->log('archived_employee_contract');
        });

        return redirect()->route('hr-contracts.index')->with('success', 'Đã lưu trữ hợp đồng, giữ nguyên file và lịch sử.');
    }
}
