@if ($paginator->hasPages())
<nav class="flex items-center justify-between gap-4 flex-wrap" aria-label="Phân trang">

    {{-- Info: "Hiển thị X-Y / Z" --}}
    <p class="text-sm text-slate-500 dark:text-slate-400 shrink-0">
        @if ($paginator->firstItem())
            Hiển thị
            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $paginator->firstItem() }}</span>
            –
            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $paginator->lastItem() }}</span>
            /
            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $paginator->total() }}</span>
            bản ghi
        @else
            {{ $paginator->count() }} bản ghi
        @endif
    </p>

    {{-- Page links --}}
    <div class="pagination-pages">

        {{-- Prev --}}
        @if ($paginator->onFirstPage())
            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-300 dark:text-slate-600 cursor-not-allowed" aria-disabled="true">
                <i class="bi bi-chevron-left text-base" aria-hidden="true"></i>
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
               class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 hover:text-slate-700 dark:hover:text-slate-200 transition-colors"
               aria-label="Trang trước">
                <i class="bi bi-chevron-left text-base" aria-hidden="true"></i>
            </a>
        @endif

        {{-- Page numbers --}}
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm text-slate-400 dark:text-slate-500 cursor-default select-none">
                    {{ $element }}
                </span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-sm font-semibold bg-pcrm-600 text-white shadow-sm cursor-default select-none">
                            {{ $page }}
                        </span>
                    @else
                        <a href="{{ $url }}"
                           class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-sm text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 hover:text-slate-900 dark:hover:text-white transition-colors"
                           aria-label="Trang {{ $page }}">
                            {{ $page }}
                        </a>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Next --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next"
               class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 hover:text-slate-700 dark:hover:text-slate-200 transition-colors"
               aria-label="Trang sau">
                <i class="bi bi-chevron-right text-base" aria-hidden="true"></i>
            </a>
        @else
            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-300 dark:text-slate-600 cursor-not-allowed" aria-disabled="true">
                <i class="bi bi-chevron-right text-base" aria-hidden="true"></i>
            </span>
        @endif

    </div>
</nav>
@endif
