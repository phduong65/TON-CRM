@php($extension = strtolower(pathinfo($fileName ?? '', PATHINFO_EXTENSION)))
@php($previewable = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'xls'], true))
@php($fileStyle = match ($extension) {
    'pdf' => ['text-red-700 dark:text-red-300', 'bi-file-earmark-text'],
    'xlsx', 'xls' => ['text-emerald-700 dark:text-emerald-300', 'bi-file-earmark-excel'],
    'docx' => ['text-blue-700 dark:text-blue-300', 'bi-file-earmark-text'],
    default => ['text-slate-600 dark:text-slate-300', 'bi-file-earmark-text'],
})
<article class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-600 dark:bg-slate-900">
    <div class="relative flex h-44 items-center justify-center overflow-hidden bg-pcrm-50 text-pcrm-600 dark:bg-slate-800 dark:text-pcrm-300">
        @if(in_array($extension, ['jpg', 'jpeg', 'png'], true))
            <img data-contract-thumbnail="{{ $thumbnailUrl }}" alt="Xem trước {{ $fileName }}" class="h-full w-full object-contain" loading="lazy" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">
            <span class="hidden text-sm font-semibold text-slate-500">Ảnh không có thumbnail</span>
        @else
            <div class="flex h-16 w-14 flex-col items-center justify-center rounded-lg border border-slate-200 bg-white shadow-sm dark:border-slate-600 dark:bg-slate-900 {{ $fileStyle[0] }}"><i class="bi {{ $fileStyle[1] }} text-xl" aria-hidden="true"></i><span class="mt-1 text-[10px] font-bold uppercase">{{ $extension }}</span></div>
        @endif
    </div>
    <div class="space-y-2 p-3"><p class="break-all text-sm font-semibold text-slate-900 dark:text-white">{{ $fileName }}</p><p class="text-xs text-slate-500 dark:text-slate-400">{{ $contract->number }}</p><div class="flex flex-wrap gap-2">
        @if($previewable)<button type="button" class="btn-secondary btn-sm" data-preview-kind="{{ in_array($extension, ['jpg', 'jpeg', 'png'], true) ? 'image' : ($extension === 'pdf' ? 'pdf' : 'document') }}" data-preview-url="{{ $previewUrl }}" data-download-url="{{ $downloadUrl }}" data-file-name="{{ $fileName }}" onclick="openContractPreview(this)"><i class="bi bi-eye" aria-hidden="true"></i> Xem</button>@endif
        <a class="btn-secondary btn-sm" href="{{ $downloadUrl }}" aria-label="Tải tệp gốc {{ $fileName }}"><i class="bi bi-download" aria-hidden="true"></i> Tải về</a>
    </div></div>
</article>
