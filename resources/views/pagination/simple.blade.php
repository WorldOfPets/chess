@if ($paginator->hasPages())
    <nav class="pagination" role="navigation" aria-label="Навигация по страницам">
        @if ($paginator->onFirstPage())
            <span class="is-disabled" aria-disabled="true" aria-label="Предыдущая страница">←</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Предыдущая страница">←</a>
        @endif

        <span class="is-active" aria-current="page">Страница {{ $paginator->currentPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Следующая страница">→</a>
        @else
            <span class="is-disabled" aria-disabled="true" aria-label="Следующая страница">→</span>
        @endif
    </nav>
@endif
