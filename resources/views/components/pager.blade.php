@props(['paginator'])
@if ($paginator->hasPages())
    <div class="pager">
        @if ($paginator->onFirstPage())<span></span>@else<a href="{{ $paginator->previousPageUrl() }}">&larr; Previous</a>@endif
        <span class="muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} total</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Next &rarr;</a>@else<span></span>@endif
    </div>
@endif
