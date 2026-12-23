@if ($paginator->hasPages())
    <nav role="navigation" aria-label="التنقل بين الصفحات" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-bold text-slate-500">
            عرض {{ $paginator->firstItem() }} إلى {{ $paginator->lastItem() }} من أصل {{ $paginator->total() }}
        </p>
        <div class="flex flex-wrap items-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 min-h-11 px-4 py-2 text-sm font-bold text-slate-500" aria-disabled="true">السابق</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center rounded-full border border-teal-100 bg-white min-h-11 px-4 py-2 text-sm font-bold text-teal-700 transition hover:bg-teal-50">السابق</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 font-bold text-slate-500" aria-hidden="true">…</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="inline-flex h-11 min-w-11 items-center justify-center rounded-full bg-teal-700 px-3 text-sm font-black text-white" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="inline-flex h-11 min-w-11 items-center justify-center rounded-full border border-teal-100 bg-white px-3 text-sm font-bold text-teal-700 transition hover:bg-teal-50" aria-label="الصفحة {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center rounded-full border border-teal-100 bg-white min-h-11 px-4 py-2 text-sm font-bold text-teal-700 transition hover:bg-teal-50">التالي</a>
            @else
                <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 min-h-11 px-4 py-2 text-sm font-bold text-slate-500" aria-disabled="true">التالي</span>
            @endif
        </div>
    </nav>
@endif
