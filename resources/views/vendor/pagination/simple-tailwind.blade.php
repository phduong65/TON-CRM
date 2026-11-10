@if ($paginator->hasPages())
<nav class="flex items-center justify-between gap-4" aria-label="Phân trang">
    @if ($paginator->onFirstPage())
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm text-slate-300 dark:text-slate-600 cursor-not-allowed">
            <i class="bi bi-chevron-left text-base" aria-hidden="true"></i>
            Trước
        </span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
            <i class="bi bi-chevron-left text-base" aria-hidden="true"></i>
            Trước
        </a>
    @endif

    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
            Sau
            <i class="bi bi-chevron-right text-base" aria-hidden="true"></i>
        </a>
    @else
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm text-slate-300 dark:text-slate-600 cursor-not-allowed">
            Sau
            <i class="bi bi-chevron-right text-base" aria-hidden="true"></i>
        </span>
    @endif
</nav>
@endif
