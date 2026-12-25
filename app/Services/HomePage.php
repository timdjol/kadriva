<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\Title;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The part of the home page that is the same for every visitor.
 */
class HomePage
{
    private const KEY = 'home-page';

    // Editing clears the cache at once; the lifetime only covers changes made past the models.
    private const SECONDS = 600;

    public function data(): array
    {
        return Cache::remember(self::KEY, self::SECONDS, fn (): array => json_decode(json_encode($this->build(), JSON_THROW_ON_ERROR), true));
    }

    public static function forget(): void
    {
        // Within a transaction other visitors still read the old rows and would cache them again.
        DB::afterCommit(fn () => Cache::forget(self::KEY));
    }

    private function build(): array
    {
        $base = fn () => Title::published()->with('genres');
        $byGenre = fn (string $slug) => $base()->whereHas('genres', fn ($query) => $query->where('slug', $slug))
            ->orderByDesc('popularity')->limit(12)->get();

        $featured = $base()->orderByDesc('popularity')->limit(12)->get();
        $newMovies = $base()->where('type', 'movie')->orderByDesc('release_date')->limit(12)->get()->map->summary();
        $movies = $base()->where('type', 'movie')->orderByDesc('popularity')->limit(12)->get()->map->summary();
        $series = $base()->where('type', 'series')->orderByDesc('popularity')->limit(12)->get()->map->summary();
        $cartoons = $byGenre('multfilm')->map->summary();
        $anime = $byGenre('anime')->map->summary();
        $collections = Collection::query()->where('is_published', true)->orderBy('sort_order')
            ->with(['titles' => fn ($query) => $query->published()->with('genres')])
            ->get()
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'slug' => $collection->slug,
                'titles' => $collection->titles->map->summary(),
            ]);

        $sections = collect([
            ['title' => 'Популярное', 'items' => $featured->map->summary()],
            ['title' => 'Новинки', 'items' => $newMovies],
            ['title' => 'Фильмы', 'items' => $movies],
            ['title' => 'Сериалы', 'items' => $series],
            ['title' => 'Мультфильмы', 'items' => $cartoons],
            ['title' => 'Аниме', 'items' => $anime],
            ...$collections->map(fn (array $collection) => ['title' => $collection['name'], 'items' => $collection['titles']]),
        ])->filter(fn (array $section) => $section['items']->isNotEmpty())->values();

        $hero = $featured->first();

        return [
            'hero' => $hero ? $hero->summary() + ['description' => $hero->description] : null,
            'featured' => $featured->take(6)->map->summary(),
            'new_movies' => $newMovies,
            'series' => $series,
            'cartoons' => $cartoons,
            'anime' => $anime,
            'collections' => $collections,
            'sections' => $sections,
        ];
    }
}
