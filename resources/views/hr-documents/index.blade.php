@extends('layouts.admin')
@section('title', 'Kho tài liệu')
@section('page-title', 'Kho tài liệu nội bộ')
@section('page-subtitle', 'Nội quy, SOP và biểu mẫu có phiên bản; theo dõi xác nhận theo từng đợt phát hành')
@section('breadcrumb', 'Nhân sự / Kho tài liệu')
@section('page-actions')
@can('manage-documents')<button type="button" onclick="openModal('create-category')" class="btn-secondary"><i class="bi bi-folder-plus" aria-hidden="true"></i> Nhóm tài liệu</button><button type="button" onclick="openModal('create-document')" class="btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm tài liệu</button>@endcan
@endsection
@section('content')
<div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    <div class="rounded-2xl bg-[#122451] p-5 text-white"><div class="flex items-start justify-between gap-3"><div><p class="text-sm font-medium text-white/80">Tài liệu phù hợp</p><p class="mt-3 text-3xl font-bold tabular-nums">{{ $documents->total() }}</p><p class="mt-1 text-xs text-white/70">Theo bộ lọc hiện tại</p></div><span class="grid h-10 w-10 place-items-center rounded-xl bg-white/15"><i class="bi bi-files text-lg" aria-hidden="true"></i></span></div></div>
    <div class="rounded-2xl bg-[#075c4b] p-5 text-white"><div class="flex items-start justify-between gap-3"><div><p class="text-sm font-medium text-white/80">Nhóm tài liệu</p><p class="mt-3 text-3xl font-bold tabular-nums">{{ $categories->count() }}</p><p class="mt-1 text-xs text-white/70">Phân loại trong kho</p></div><span class="grid h-10 w-10 place-items-center rounded-xl bg-white/15"><i class="bi bi-folder2-open text-lg" aria-hidden="true"></i></span></div></div>
    <div class="rounded-2xl bg-[#81304a] p-5 text-white sm:col-span-2 xl:col-span-1"><div class="flex items-start justify-between gap-3"><div><p class="text-sm font-medium text-white/80">Đang hiển thị</p><p class="mt-3 text-3xl font-bold tabular-nums">{{ $documents->count() }}</p><p class="mt-1 text-xs text-white/70">Tài liệu trên trang này</p></div><span class="grid h-10 w-10 place-items-center rounded-xl bg-white/15"><i class="bi bi-layout-text-window-reverse text-lg" aria-hidden="true"></i></span></div></div>
</div>
<section class="card mb-5 p-4 sm:p-5" aria-label="Tìm và lọc tài liệu">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-bold">Danh sách tài liệu</h2><p class="mt-1 text-sm text-slate-500">Tìm nhanh và chọn nhóm tài liệu cần xem.</p></div><span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ $documents->total() }} tài liệu</span></div>
    <form method="GET" class="flex flex-wrap items-end gap-3"><div class="min-w-48 flex-1"><label for="hr-search" class="form-label">Tìm kiếm</label><input id="hr-search" name="search" class="form-input w-full" value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên tài liệu..."></div>@if(request()->filled('category_id'))<input type="hidden" name="category_id" value="{{ request('category_id') }}">@endif<button class="btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Tìm kiếm</button><a href="{{ route('hr-documents.index') }}" class="btn-secondary">Xóa lọc</a></form>
    <nav class="mt-5 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4 dark:border-slate-700" aria-label="Nhóm tài liệu"><a class="{{ !request()->filled('category_id') ? 'btn-primary' : 'btn-secondary' }} btn-sm" @if(!request()->filled('category_id')) aria-current="page" @endif href="{{ route('hr-documents.index', array_filter(['search' => request('search')])) }}">Tất cả nhóm</a>@foreach($categories as $category)<span class="inline-flex items-center gap-1"><a class="{{ (string) request('category_id') === (string) $category->id ? 'btn-primary' : 'btn-secondary' }} btn-sm" @if((string) request('category_id') === (string) $category->id) aria-current="page" @endif href="{{ route('hr-documents.index', array_filter(['category_id' => $category->id, 'search' => request('search')])) }}">{{ $category->name }}</a>@can('manage-documents')<button type="button" class="btn-ghost btn-sm" aria-label="Sửa nhóm {{ $category->name }}" onclick="openModal('category-{{ $category->id }}')"><i class="bi bi-pencil" aria-hidden="true"></i></button>@endcan</span>@endforeach</nav>
</section>
<div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
@forelse($documents as $document)
@php
    $version = $document->latestVersion;
    $manager = $access->manages(auth()->user(), $document->branch_id, 'manage-documents');
@endphp
@if($version)
<article class="card flex flex-col p-5"><div class="flex items-start gap-3"><span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi bi-file-earmark-text text-xl" aria-hidden="true"></i></span><div class="min-w-0 flex-1"><p class="text-xs font-semibold text-pcrm-600 dark:text-pcrm-300">{{ $document->code }} · {{ $document->category?->name ?? 'Chưa phân nhóm' }}</p><h2 class="mt-1 break-words text-base font-bold leading-6">{{ $version->title }}</h2></div><span class="shrink-0 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-100">v{{ $version->number }}</span></div>
<div class="mt-4 flex flex-wrap items-center gap-2 text-xs"><span class="rounded-full px-2.5 py-1 font-semibold {{ $document->archived_at ? 'bg-slate-100 text-slate-600' : (!$version->published_at ? 'bg-amber-50 text-amber-800' : ($version->isEffective() ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600')) }}">{{ $document->archived_at ? 'Đã lưu trữ' : (!$version->published_at ? 'Bản nháp' : ($version->isEffective() ? 'Đang hiệu lực' : 'Ngoài thời gian hiệu lực')) }}</span><span class="text-slate-500"><i class="bi bi-calendar3 mr-1" aria-hidden="true"></i>{{ $version->effective_from->format('d/m/Y') }} → {{ $version->effective_to?->format('d/m/Y') ?? 'Không giới hạn' }}</span></div>
<p class="my-4 line-clamp-2 min-h-10 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $version->content ?: ($version->file_name ? 'Tài liệu đính kèm: '.$version->file_name : 'Chưa có nội dung mô tả.') }}</p>
@if($manager && $version->published_at)<div class="mb-4 flex items-center gap-2 rounded-xl bg-pcrm-50 px-3 py-2.5 text-sm font-medium text-pcrm-800 dark:bg-pcrm-950 dark:text-pcrm-100"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ $version->acknowledged_count ?? 0 }}/{{ $version->recipients_count ?? 0 }} người đã xác nhận</div>@endif
<div class="mt-auto flex flex-wrap gap-2 border-t border-slate-100 pt-4 dark:border-slate-700"><a class="btn-secondary" href="{{ route('hr-documents.show', $version) }}"><i class="bi bi-eye" aria-hidden="true"></i> {{ $manager ? 'Xem & theo dõi' : 'Đọc tài liệu' }}</a>
@if($manager && !$document->archived_at)<button class="btn-primary" type="button" onclick="openModal('document-{{ $document->id }}')">{{ $version->published_at ? 'Tạo phiên bản mới' : 'Sửa bản nháp' }}</button>
@can('publish-documents')@if(!$version->published_at)<button type="button" class="btn-secondary" onclick="openModal('publish-document-{{ $version->id }}')">Phát hành</button>@endif @endcan
<button type="button" class="btn-ghost" onclick="openModal('archive-document-{{ $document->id }}')">Lưu trữ</button>@endif</div>
</article>
@endif
@empty<div class="card col-span-full p-10 text-center"><span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-700"><i class="bi bi-folder2-open text-xl" aria-hidden="true"></i></span><p class="mt-3 font-semibold">Chưa có tài liệu phù hợp</p><p class="mt-1 text-sm text-slate-500">Thử đổi từ khóa hoặc chọn nhóm tài liệu khác.</p></div>@endforelse
</div><div class="mt-5">{{ $documents->links() }}</div>
@can('manage-documents')
@include('hr-documents.partials.form-modal', ['document' => null, 'version' => null, 'modalId' => 'create-document', 'modalTitle' => 'Thêm tài liệu'])
@foreach($documents as $document)
@if($access->manages(auth()->user(), $document->branch_id, 'manage-documents') && !$document->archived_at && $document->latestVersion)
@include('hr-documents.partials.form-modal', ['version' => $document->latestVersion, 'modalId' => 'document-'.$document->id, 'modalTitle' => 'Soạn tài liệu · '.$document->code])
@include('hr.partials.modal-start', ['modalId' => 'archive-document-'.$document->id, 'modalTitle' => 'Lưu trữ tài liệu'])
<form class="space-y-4 p-5" method="POST" action="{{ route('hr-documents.archive', $document) }}">@csrf<p>Ngừng hiển thị tài liệu cho người nhận. Phiên bản và lịch sử xác nhận được giữ lại.</p><button type="submit" class="btn-danger">Xác nhận lưu trữ</button></form>
@include('hr.partials.modal-end')
@can('publish-documents')
@if(!$document->latestVersion->published_at)
@include('hr.partials.modal-start', ['modalId' => 'publish-document-'.$document->latestVersion->id, 'modalTitle' => 'Phát hành tài liệu'])
<form class="space-y-4 p-5" method="POST" action="{{ route('hr-documents.publish', $document->latestVersion) }}">@csrf<p>Chốt nội dung và người nhận của phiên bản này. Sau phát hành, thay đổi nội dung sẽ tạo phiên bản mới.</p><button type="submit" class="btn-primary">Xác nhận phát hành</button></form>
@include('hr.partials.modal-end')
@endif
@endcan
@endif
@endforeach
@foreach(collect([new \App\Models\DocumentCategory()])->concat($categories) as $category)
@php
    $modalId = $category->exists ? 'category-'.$category->id : 'create-category';
    $modalTitle = $category->exists ? 'Sửa nhóm tài liệu' : 'Thêm nhóm tài liệu';
@endphp
@include('hr.partials.modal-start')
<form class="space-y-4 p-5" method="POST" action="{{ $category->exists ? route('hr-document-categories.update', $category) : route('hr-document-categories.store') }}">@csrf @if($category->exists) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors')<label class="form-label" for="{{ $modalId }}-name">Tên nhóm</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="100" value="{{ old('_modal') === $modalId ? old('name') : $category->name }}"><button type="submit" class="btn-primary">Lưu nhóm</button></form>
@include('hr.partials.modal-end')
@endforeach
@endcan
@include('hr.partials.modal-script')
@endsection
