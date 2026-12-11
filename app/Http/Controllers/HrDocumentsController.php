<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrDocumentCategoryRequest;
use App\Http\Requests\HrDocumentRequest;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentVersion;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrPublicationService;
use App\Services\Hr\PrivateUpload;
use App\Support\TableSort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class HrDocumentsController extends Controller
{
    public function index(Request $request, HrAccess $access)
    {
        $user = $request->user();
        $query = Document::with(['versions' => function ($q) use ($user) {
            $q->where(function ($v) use ($user) {
                if ($user->can('manage-documents') && $user->can('manage-hr-all-branches')) {
                    $v->whereRaw('1 = 1');
                } elseif ($user->can('manage-documents') && $user->can('view-hr-team') && $user->employee?->branch_id) {
                    $v->whereHas('document', fn ($d) => $d->where('branch_id', $user->employee->branch_id));
                } else {
                    $v->whereRaw('1 = 0');
                }
                $v->orWhere(fn ($r) => $r->whereNotNull('published_at')->whereHas('recipients', fn ($p) => $p->where('employee_id', $user->employee?->id ?? 0)));
            })->withCount(['recipients', 'recipients as acknowledged_count' => fn ($r) => $r->whereNotNull('acknowledged_at')]);
        }, 'versions.document', 'category']);
        $query->where(function ($q) use ($user) {
            if ($user->can('manage-documents')) {
                if ($user->can('manage-hr-all-branches')) {
                    $q->whereRaw('1 = 1');
                } elseif ($user->can('view-hr-team') && $user->employee?->branch_id) {
                    $q->where('branch_id', $user->employee->branch_id);
                } else {
                    $q->whereRaw('1 = 0');
                }
            } else {
                $q->whereRaw('1 = 0');
            }
            $q->orWhereHas('versions.recipients', fn ($r) => $r->where('employee_id', $user->employee?->id ?? 0));
        });
        if ($request->filled('search')) {
            $search = mb_substr((string) $request->query('search'), 0, 100);
            $query->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhereHas('versions', function ($v) use ($search, $user) {
                $v->where('title', 'like', "%{$search}%")->where(function ($visible) use ($user) {
                    if ($user->can('manage-documents') && $user->can('manage-hr-all-branches')) {
                        $visible->whereRaw('1 = 1');
                    } elseif ($user->can('manage-documents') && $user->can('view-hr-team') && $user->employee?->branch_id) {
                        $visible->whereHas('document', fn ($d) => $d->where('branch_id', $user->employee->branch_id));
                    } else {
                        $visible->whereRaw('1 = 0');
                    }
                    $visible->orWhere(fn ($p) => $p->whereNotNull('published_at')->whereHas('recipients', fn ($r) => $r->where('employee_id', $user->employee?->id ?? 0)));
                });
            }));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }
        $documents = $query->latest()->paginate(12)->withQueryString();
        foreach ($documents as $document) {
            $document->setRelation('latestVersion', $document->versions->sortByDesc('number')->first());
        }
        $categories = DocumentCategory::orderBy('name')->get();

        return view('hr-documents.index', compact('documents', 'categories', 'access') + $access->options($user));
    }

    public function store(HrDocumentRequest $request, HrAccess $access, PrivateUpload $upload)
    {
        return $this->save($request, new Document, $access, $upload);
    }

    public function update(HrDocumentRequest $request, Document $document, HrAccess $access, PrivateUpload $upload)
    {
        abort_unless($access->manages($request->user(), $document->branch_id, 'manage-documents'), 403);

        return $this->save($request, $document, $access, $upload);
    }

    private function save(HrDocumentRequest $request, Document $document, HrAccess $access, PrivateUpload $upload)
    {
        $data = $request->validated();
        $access->recipients($request->user(), $data);
        $path = $upload->store($request->file('file'), 'hr/documents');
        try {
            DB::transaction(function () use ($request, $document, $data, $path) {
                if ($document->exists) {
                    $document = Document::lockForUpdate()->findOrFail($document->id);
                    abort_if($document->archived_at, 409, 'Tài liệu đã lưu trữ.');
                }
                $document->fill(['code' => $data['code'], 'category_id' => $data['category_id'] ?? null]);
                if (! $document->exists) {
                    $document->created_by = $request->user()->id;
                    $document->branch_id = $request->user()->can('manage-hr-all-branches') ? null : $request->user()->employee?->branch_id;
                }
                $document->save();
                $latest = $document->versions()->orderByDesc('number')->first();
                $version = $latest && ! $latest->published_at ? $latest : new DocumentVersion(['document_id' => $document->id, 'number' => ($latest?->number ?? 0) + 1]);
                $version->fill(collect($data)->except(['code', 'category_id', 'file', 'target', 'target_ids'])->all());
                $version->audience = ['target' => $data['target'], 'target_ids' => $data['target_ids'] ?? []];
                $version->file_path = $path ?? $latest?->file_path;
                $version->file_name = $path ? $request->file('file')->getClientOriginalName() : $latest?->file_name;
                if (blank($version->content) && ! $version->file_path) {
                    throw ValidationException::withMessages(['content' => 'Nhập nội dung hoặc tải tài liệu đính kèm.']);
                }
                $version->created_by = $request->user()->id;
                $version->save();
                activity()->performedOn($version)->causedBy($request->user())->log('saved_document_draft');
            });
        } catch (\Throwable $e) {
            $upload->discard($path);
            throw $e;
        }

        return redirect()->route('hr-documents.index')->with('success', 'Đã lưu bản nháp. Bản đã xuất bản được giữ nguyên.');
    }

    public function show(Request $request, DocumentVersion $version, HrAccess $access)
    {
        $version->load('document');
        // Chế độ quản trị (danh sách người nhận) chỉ cho người vào được khu vực Nhân sự.
        $manager = $request->user()->can('access-hr') && $access->manages($request->user(), $version->document?->branch_id, 'manage-documents');
        $recipient = $version->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->first();
        abort_unless($version->document && ($manager || ($recipient && $version->isEffective())), 403);
        if ($recipient && ! $recipient->opened_at) {
            $recipient->update(['opened_at' => now()->utc()]);
        }
        $recipients = null;
        if ($manager) {
            $recipientsQuery = $version->recipients()->with('employee')->orderBy('id');
            TableSort::apply($recipientsQuery, $request, [
                'employee' => fn ($q, $dir) => $q->orderBy(\App\Models\Employee::query()->select('name')->whereColumn('employees.id', 'document_recipients.employee_id')->limit(1), $dir),
                'opened_at' => 'document_recipients.opened_at',
                'acknowledged_at' => 'document_recipients.acknowledged_at',
            ], null, 'asc', 'document_recipients.id');
            $recipients = $recipientsQuery->paginate(30)->withQueryString();
        }

        return view('hr-documents.show', compact('version', 'recipient', 'recipients', 'manager'));
    }

    public function download(Request $request, DocumentVersion $version, HrAccess $access)
    {
        $version->load('document');
        $manager = $version->document && $request->user()->can('access-hr') && $access->manages($request->user(), $version->document->branch_id, 'manage-documents');
        abort_unless($manager || ($version->isEffective() && $version->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->exists()), 403);
        abort_unless($version->file_path && Storage::disk('local')->exists($version->file_path), 404);
        activity()->performedOn($version)->causedBy($request->user())->log('downloaded_document_version');

        return Storage::disk('local')->download($version->file_path, $version->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function publish(Request $request, DocumentVersion $version, HrPublicationService $service)
    {
        $service->publish($version, $request->user());

        return redirect()->route('hr-documents.index')->with('success', 'Đã phát hành tài liệu và chốt danh sách người nhận. Thông báo được xử lý bởi scheduler.');
    }

    public function acknowledge(Request $request, DocumentVersion $version)
    {
        DB::transaction(function () use ($request, $version) {
            Document::lockForUpdate()->findOrFail($version->document_id);
            $version = DocumentVersion::lockForUpdate()->findOrFail($version->id);
            abort_unless($version->isEffective() && $version->requires_acknowledgement, 403);
            $recipient = $version->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->lockForUpdate()->firstOrFail();
            if (! $recipient->acknowledged_at) {
                $recipient->update(['opened_at' => $recipient->opened_at ?? now()->utc(), 'acknowledged_at' => now()->utc()]);
                activity()->performedOn($version)->causedBy($request->user())->log('acknowledged_document_version');
            }
        });

        return redirect()->route('hr-documents.show', $version)->with('success', 'Đã ghi nhận xác nhận của bạn.');
    }

    public function archive(Request $request, Document $document, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $document->branch_id, 'manage-documents'), 403);
        DB::transaction(function () use ($document, $request) {
            $document = Document::lockForUpdate()->findOrFail($document->id);
            $document->update(['archived_at' => now()->utc()]);
            activity()->performedOn($document)->causedBy($request->user())->log('archived_document');
        });

        return redirect()->route('hr-documents.index')->with('success', 'Đã lưu trữ tài liệu.');
    }

    public function storeCategory(HrDocumentCategoryRequest $request)
    {
        DB::transaction(function () use ($request) {
            $category = DocumentCategory::create($request->validated());
            activity()->performedOn($category)->causedBy($request->user())->log('created_document_category');
        });

        return redirect()->route('hr-documents.index')->with('success', 'Đã tạo nhóm tài liệu.');
    }

    public function updateCategory(HrDocumentCategoryRequest $request, DocumentCategory $category)
    {
        DB::transaction(function () use ($request, $category) {
            $category = DocumentCategory::lockForUpdate()->findOrFail($category->id);
            $category->update($request->validated());
            activity()->performedOn($category)->causedBy($request->user())->log('updated_document_category');
        });

        return redirect()->route('hr-documents.index')->with('success', 'Đã sửa nhóm tài liệu.');
    }
}
