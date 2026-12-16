<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContractCompanyRequest;
use App\Http\Requests\ContractPreviewRequest;
use App\Http\Requests\ContractTemplateRequest;
use App\Models\Branch;
use App\Models\ContractCompanySetting;
use App\Models\ContractTemplate;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Position;
use App\Models\Team;
use App\Services\Hr\ContractDocumentService;
use App\Services\Hr\ContractFieldCatalog;
use App\Services\Hr\ContractFieldValues;
use App\Services\Hr\ContractHtmlSanitizer;
use App\Services\Hr\ContractHtmlToText;
use App\Services\Hr\ContractRenderer;
use App\Services\Hr\ContractTemplateService;
use App\Services\Hr\ContractTextToHtml;
use App\Services\Hr\HrAccess;
use App\Services\Hr\PrivateUpload;
use Database\Seeders\ContractTemplateSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ContractTemplatesController extends Controller
{
    public function index(Request $request, ContractTemplateService $library)
    {
        $templates = $library->visible($request->user())->orderBy('id')->get();
        $branches = $library->branches($request->user());
        $teams = Team::whereIn('branch_id', $branches->pluck('id'))->orderBy('name')->get();
        $positions = Position::orderBy('name')->get();
        $companies = ContractCompanySetting::whereIn('branch_id', $branches->pluck('id'))->get()->keyBy('branch_id');
        $fieldCatalog = ContractFieldCatalog::forEditor();

        return view('hr-contracts.templates', compact('templates', 'branches', 'teams', 'positions', 'companies', 'fieldCatalog'));
    }

    public function editor(Request $request, ContractTemplate $template, ContractTemplateService $library, ContractHtmlSanitizer $sanitizer, ContractTextToHtml $converter)
    {
        $library->authorize($request->user(), $template);
        $converted = $template->content_format !== 'html';

        return response()->json([
            'id' => $template->id,
            'name' => $template->name,
            'branch_id' => $template->branch_id,
            'employment_group' => $template->employment_group,
            'type_codes' => array_values($template->type_codes ?? []),
            'team_ids' => array_values($template->team_ids ?? []),
            'position_ids' => array_values($template->position_ids ?? []),
            'content_format' => $template->content_format ?: 'text',
            'html' => $converted ? $converter->convert((string) $template->content) : $sanitizer->clean((string) $template->content),
            'converted' => $converted,
            'file_name' => $template->file_name,
            'source_key' => $template->source_key,
            'writable' => $template->branch_id ? true : $request->user()->can('manage-hr-all-branches'),
            'update_url' => route('contract-templates.update', $template),
            'catalog' => ContractFieldCatalog::forEditor(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function samples(Request $request, HrAccess $access)
    {
        $term = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        $like = '%'.addcslashes($term, '%_\\').'%';
        $employees = $access->employees($request->user())
            ->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'code', 'branch_id']);
        $contracts = EmployeeContract::whereIn('employee_id', $employees->pluck('id'))->orderByDesc('id')
            ->get(['id', 'employee_id', 'number'])->unique('employee_id')->keyBy('employee_id');

        return response()->json(['data' => $employees->map(fn (Employee $e) => [
            'employee_id' => $e->id,
            'contract_id' => $contracts->get($e->id)?->id,
            'branch_id' => $e->branch_id,
            'label' => implode(' · ', array_filter([$e->name, $e->code, $contracts->get($e->id)?->number])),
        ])->values()])->header('Cache-Control', 'private, no-store');
    }

    public function renderPreview(ContractPreviewRequest $request, ContractTemplateService $library, HrAccess $access, ContractFieldValues $fields, ContractRenderer $renderer)
    {
        $user = $request->user();
        if ($request->filled('template_id')) {
            $library->authorize($user, ContractTemplate::findOrFail($request->integer('template_id')));
        }
        $contract = null;
        $employee = null;
        if (! $request->boolean('blank')) {
            if ($request->filled('contract_id')) {
                $contract = EmployeeContract::findOrFail($request->integer('contract_id'));
                $employee = Employee::findOrFail($contract->employee_id);
            } elseif ($request->filled('employee_id')) {
                $employee = Employee::findOrFail($request->integer('employee_id'));
            }
            if ($employee) {
                $access->employee($user, $employee);
                $employee->load(['hrProfile', 'branch']);
            }
        }

        $branches = $library->branches($user);
        $branchId = $request->filled('branch_id') ? $request->integer('branch_id') : ($employee?->branch_id ?? $branches->first()?->id);
        abort_unless($branchId && $branches->contains('id', $branchId), 403);
        $company = ContractCompanySetting::where('branch_id', $branchId)->first()
            ?? new ContractCompanySetting(['branch_id' => $branchId, 'company_name' => $branches->firstWhere('id', $branchId)->name]);

        $values = $fields->for($contract, $employee, $company);
        if ($employee && ! $access->sensitive($user, $employee)) {
            foreach (array_keys($values) as $key) {
                if (ContractFieldCatalog::isSensitive($key)) {
                    $values[$key] = null;
                }
            }
        }
        $missing = array_keys(array_filter(['Địa chỉ' => $company->address, 'Mã số thuế' => $company->tax_number, 'Điện thoại' => $company->phone], fn ($value) => blank($value)));

        return response()->json([
            'html' => $renderer->render((string) $request->input('html'), $values, ContractRenderer::PREVIEW, $contract === null),
            'company_missing' => $missing !== [],
            'missing_fields' => $missing,
            'company_url' => route('contract-templates.index', ['section' => 'company', 'branch_id' => $branchId]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, ContractTemplate $template, ContractTemplateService $library, ContractDocumentService $documents, HrAccess $access)
    {
        $library->authorize($request->user(), $template);
        $contract = EmployeeContract::with('employee')->findOrFail($request->validate(['contract_id' => ['required', 'integer']])['contract_id']);
        $access->employee($request->user(), $contract->employee);
        abort_if($template->branch_id && (int) $template->branch_id !== (int) $contract->employee->branch_id, 403);
        $documents->snapshot($contract, $template, $request->user());
        $content = ContractDocumentService::displayContent($contract->document_content);
        if ($request->boolean('download')) {
            return $documents->word($content, $contract->number);
        }

        return response()->json(['content' => $content])->header('Cache-Control', 'private, no-store');
    }

    public function store(ContractTemplateRequest $request, ContractTemplateService $library, PrivateUpload $upload)
    {
        return $this->save($request, new ContractTemplate, $library, $upload);
    }

    public function update(ContractTemplateRequest $request, ContractTemplate $template, ContractTemplateService $library, PrivateUpload $upload)
    {
        $library->authorize($request->user(), $template, true);

        return $this->save($request, $template, $library, $upload);
    }

    private function save(ContractTemplateRequest $request, ContractTemplate $template, ContractTemplateService $library, PrivateUpload $upload)
    {
        $data = $request->safe()->except(['file', 'read_word_content', 'content_format']);
        $format = $request->contentFormat();
        if ($request->readsWord()) {
            $data['content'] = app(ContractDocumentService::class)->readWord($request->file('file'));
        } elseif ($format === 'html') {
            $data['content'] = app(ContractHtmlSanitizer::class)->clean($data['content']);
        }
        $data['content_format'] = $format;
        $data['team_ids'] = $data['team_ids'] ?? [];
        $data['position_ids'] = $data['position_ids'] ?? [];
        $branch = ! empty($data['branch_id']) ? (int) $data['branch_id'] : null;
        abort_unless($branch ? $library->branches($request->user())->contains('id', $branch) : $request->user()->can('manage-hr-all-branches'), 403);
        if ($branch && Team::whereIn('id', $data['team_ids'])->where('branch_id', '!=', $branch)->exists()) {
            throw ValidationException::withMessages(['team_ids' => 'Phòng ban phải thuộc chi nhánh của mẫu.']);
        }
        $path = $upload->store($request->file('file'), 'hr/contract-templates');
        try {
            DB::transaction(function () use ($request, $template, $library, $data, $path) {
                if ($template->exists) {
                    $template = ContractTemplate::lockForUpdate()->findOrFail($template->id);
                    $library->authorize($request->user(), $template, true);
                }
                $template->fill($data);
                if ($path) {
                    $template->file_path = $path;
                    $template->file_name = $request->file('file')->getClientOriginalName();
                }
                $template->created_by ??= $request->user()->id;
                $template->save();
                activity()->performedOn($template)->causedBy($request->user())->log('saved_contract_template');
            });
        } catch (\Throwable $e) {
            $upload->discard($path);
            throw $e;
        }

        return redirect()->route('contract-templates.index')->with('success', 'Đã lưu mẫu hợp đồng.');
    }

    public function duplicate(Request $request, ContractTemplate $template, ContractTemplateService $library)
    {
        $library->authorize($request->user(), $template);
        $branchId = $request->user()->can('manage-hr-all-branches') ? $template->branch_id : $request->user()->employee?->branch_id;
        abort_unless($request->user()->can('manage-hr-all-branches') || $library->branches($request->user())->contains('id', $branchId), 403);
        DB::transaction(function () use ($request, $template, $branchId) {
            $copy = $template->replicate(['source_key']);
            $copy->name = $template->name.' · Bản sao';
            $copy->branch_id = $branchId;
            $copy->created_by = $request->user()->id;
            $copy->save();
            activity()->performedOn($copy)->causedBy($request->user())->log('duplicated_contract_template');
        });

        return redirect()->route('contract-templates.index')->with('success', 'Đã nhân bản nội dung mẫu.');
    }

    public function download(Request $request, ContractTemplate $template, ContractTemplateService $library, ContractDocumentService $documents)
    {
        $library->authorize($request->user(), $template);
        if ($request->boolean('source')) {
            abort_unless($template->file_path && Storage::disk('local')->exists($template->file_path), 404);

            return Storage::disk('local')->download($template->file_path, $template->file_name, ['Cache-Control' => 'private, no-store']);
        }

        if ($template->content_format === 'html') {
            return $documents->wordFromHtml(app(ContractRenderer::class)->render((string) $template->content, [], ContractRenderer::BLANK), $template->name);
        }

        return $documents->word($template->content, $template->name);
    }

    public function destroy(Request $request, ContractTemplate $template, ContractTemplateService $library)
    {
        DB::transaction(function () use ($request, $template, $library) {
            $template = ContractTemplate::lockForUpdate()->findOrFail($template->id);
            $library->authorize($request->user(), $template, true);
            $template->delete();
            activity()->performedOn($template)->causedBy($request->user())->log('archived_contract_template');
        });

        return redirect()->route('contract-templates.index')->with('success', 'Đã lưu trữ mẫu; nội dung hợp đồng đã lập được giữ nguyên.');
    }

    public function restore(Request $request)
    {
        abort_unless($request->user()->can('manage-hr-all-branches'), 403);
        DB::transaction(function () use ($request) {
            ContractTemplate::withTrashed()->whereNotNull('source_key')->lockForUpdate()->get();
            (new ContractTemplateSeeder)->run();
            activity()->causedBy($request->user())->log('restored_default_contract_templates');
        });

        return redirect()->route('contract-templates.index')->with('success', 'Đã khôi phục 5 mẫu gốc.');
    }

    public function company(ContractCompanyRequest $request, ContractTemplateService $library)
    {
        abort_unless($library->branches($request->user())->contains('id', $request->integer('branch_id')), 403);
        DB::transaction(function () use ($request) {
            Branch::lockForUpdate()->findOrFail($request->integer('branch_id'));
            $company = ContractCompanySetting::updateOrCreate(['branch_id' => $request->integer('branch_id')], $request->validated());
            activity()->performedOn($company)->causedBy($request->user())->log('updated_contract_company');
        });

        return redirect()->route('contract-templates.index', ['section' => 'company'])->with('success', 'Đã lưu thông tin công ty trên hợp đồng.');
    }
}
