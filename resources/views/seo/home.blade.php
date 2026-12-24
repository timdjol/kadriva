<h1>Фильмы и сериалы на Kadriva</h1>
<p>Легальный каталог фильмов и сериалов с официальными вариантами просмотра.</p>
@if ($movies->isNotEmpty())
<h2>Популярные фильмы</h2>
@include('seo.list', ['titles' => $movies])
@endif
@if ($series->isNotEmpty())
<h2>Популярные сериалы</h2>
@include('seo.list', ['titles' => $series])
@endif
<p><a href="/catalog">Весь каталог</a></p>
