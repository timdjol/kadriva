<?php

namespace Tests\Unit;

use App\Models\Genre;
use App\Services\Tmdb\TmdbImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TmdbImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_importer_stores_localized_title_credits_and_trailer(): void
    {
        config([
            'services.tmdb.url' => 'https://api.themoviedb.org/3',
            'services.tmdb.token' => 'test-token',
        ]);

        Http::fake([
            '*/movie/21028*' => Http::response([
                'id' => 21028,
                'title' => 'Москва слезам не верит',
                'original_title' => 'Москва слезам не верит',
                'overview' => 'История трёх подруг.',
                'release_date' => '1980-02-11',
                'vote_average' => 8.4,
                'popularity' => 40,
                'runtime' => 150,
                'poster_path' => '/poster.jpg',
                'genres' => [['id' => 18, 'name' => 'драма']],
                'credits' => ['cast' => [['name' => 'Вера Алентова', 'character' => 'Катерина']]],
                'videos' => ['results' => [['site' => 'YouTube', 'type' => 'Trailer', 'key' => 'abc123']]],
                'release_dates' => ['results' => [
                    ['iso_3166_1' => 'BR', 'release_dates' => [['certification' => 'L']]],
                    ['iso_3166_1' => 'RU', 'release_dates' => [['certification' => ''], ['certification' => '12+']]],
                ]],
            ]),
        ]);

        $title = app(TmdbImporter::class)->import(21028, 'movie', true);

        $this->assertSame('Москва слезам не верит', $title->name);
        $this->assertTrue($title->is_published);
        $this->assertSame('Вера Алентова', $title->credits->first()->name);
        $this->assertSame('Драма', $title->genres->first()->name);
        $this->assertSame('12+', $title->age_rating);
        $this->assertDatabaseHas('video_sources', ['title_id' => $title->id, 'mode' => 'TRAILER']);
    }

    public function test_reimport_keeps_editorial_changes_and_adopts_existing_genre(): void
    {
        config(['services.tmdb.token' => 'test-token']);
        $genre = Genre::create(['name' => 'Драма', 'slug' => 'drama']);
        Http::fake(['*' => Http::response([
            'id' => 5, 'title' => 'Имя из TMDB', 'overview' => 'Текст', 'poster_path' => '/p.jpg', 'backdrop_path' => '/b.jpg',
            'vote_average' => 7.5, 'genres' => [['id' => 18, 'name' => 'драма']],
            'videos' => ['results' => [['site' => 'YouTube', 'type' => 'Trailer', 'key' => 'new']]],
        ])]);

        $title = app(TmdbImporter::class)->import(5);
        $this->assertFalse($title->is_published);
        $this->assertSame([$genre->id], $title->genres->pluck('id')->all());

        $title->update(['name' => 'Правка редактора', 'slug' => 'my-slug', 'is_published' => true, 'rating' => 1]);
        $title->videoSources()->update(['is_active' => false]);
        $again = app(TmdbImporter::class)->import(5);

        $this->assertSame($title->id, $again->id);
        $this->assertSame('Правка редактора', $again->name);
        $this->assertSame('my-slug', $again->slug);
        $this->assertTrue($again->is_published);
        $this->assertEquals(7.5, $again->rating);
        $this->assertFalse($again->videoSources()->sole()->is_active);
    }

    public function test_japanese_animation_series_gets_anime_genre_and_episodes(): void
    {
        config(['services.tmdb.token' => 'test-token']);
        Http::fake([
            '*/tv/7/season/1*' => Http::response(['id' => 71, 'name' => 'Сезон 1', 'overview' => 'О сезоне', 'episodes' => [
                ['id' => 711, 'episode_number' => 1, 'name' => '', 'air_date' => ''],
            ]]),
            '*/tv/7?*' => Http::response([
                'id' => 7, 'name' => 'Аниме', 'overview' => 'Текст', 'poster_path' => '/p.jpg', 'backdrop_path' => '/b.jpg',
                'original_language' => 'ja', 'genres' => [['id' => 16, 'name' => 'мультфильм']],
                'seasons' => [['season_number' => 0], ['season_number' => 1]],
                'content_ratings' => ['results' => [['iso_3166_1' => 'US', 'rating' => 'TV-14']]],
            ]),
        ]);

        $title = app(TmdbImporter::class)->import(7, 'series');

        $this->assertEqualsCanonicalizing(['multfilm', 'anime'], $title->genres->pluck('slug')->all());
        $this->assertSame('TV-14', $title->age_rating);
        $this->assertCount(1, $title->seasons);
        $this->assertSame('Серия 1', $title->seasons[0]->episodes[0]->name);
    }
}
