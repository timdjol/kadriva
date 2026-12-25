<article>
    <h1>{{ $title->name }}</h1>
    @if ($title->original_name && $title->original_name !== $title->name)<p>{{ $title->original_name }}</p>@endif
    <p>{{ implode(' · ', array_filter([
        $title->type === 'series' ? 'Сериал' : 'Фильм',
        $title->release_year,
        $title->runtime_minutes ? $title->runtime_minutes.' мин' : null,
        $title->age_rating,
        (float) $title->rating > 0 ? 'рейтинг TMDB '.$title->rating : null,
    ])) }}</p>
    @if ($title->genres->isNotEmpty())<p>Жанры: {{ $title->genres->pluck('name')->implode(', ') }}</p>@endif
    @if ($title->poster_url)<img src="{{ $title->poster_url }}" alt="Постер: {{ $title->name }}" width="250" loading="lazy">@endif
    @if ($title->description)<p>{{ $title->description }}</p>@endif
    @if ($title->credits->isNotEmpty())<p>В ролях: {{ $title->credits->pluck('name')->implode(', ') }}</p>@endif
    @foreach ($title->seasons as $season)
    <h2>{{ $season->name ?: 'Сезон '.$season->number }}</h2>
    <ol>
        @foreach ($season->episodes as $episode)
        <li value="{{ $episode->number }}">{{ $episode->name }}</li>
        @endforeach
    </ol>
    @endforeach
</article>
