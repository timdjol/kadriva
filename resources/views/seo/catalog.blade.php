<h1>Каталог фильмов и сериалов</h1>
@include('seo.list', ['titles' => $page->items()])
@if ($page->hasPages())
<p>
    @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">Предыдущая страница</a>@endif
    Страница {{ $page->currentPage() }} из {{ $page->lastPage() }}
    @if ($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}">Следующая страница</a>@endif
</p>
@endif
