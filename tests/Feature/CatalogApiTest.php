<?php

namespace Tests\Feature;

use App\Models\Genre;
use App\Models\Provider;
use App\Models\Title;
use App\Models\VideoSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_filters_and_search_return_published_titles(): void
    {
        $genre = Genre::create(['name' => 'Драма', 'slug' => 'drama']);
        $title = Title::create([
            'type' => 'movie',
            'slug' => 'test-film',
            'name' => 'Тестовый фильм',
            'release_year' => 2026,
            'rating' => 8.2,
            'popularity' => 50,
            'is_published' => true,
        ]);
        $title->genres()->attach($genre);
        Title::create(['type' => 'series', 'slug' => 'hidden', 'name' => 'Скрытый', 'is_published' => false]);

        $this->getJson("/api/v1/titles?type=movie&genre={$genre->id}&year=2026&rating=8")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Тестовый фильм');

        $title->credits()->create(['name' => 'Вера Алентова', 'position' => 0]);

        $this->getJson('/api/v1/search?q='.urlencode('Тестовый'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $title->id);

        $this->getJson('/api/v1/search?q='.urlencode('Алентова').'&limit=8')
            ->assertOk()
            ->assertJsonPath('data.0.id', $title->id);

        $this->getJson("/api/v1/titles/{$title->id}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'test-film')
            ->assertJsonPath('data.rating_source', 'TMDB');
    }

    public function test_home_returns_catalog_sections_and_country_detection(): void
    {
        Title::create([
            'type' => 'movie', 'slug' => 'popular', 'name' => 'Популярный', 'popularity' => 80, 'is_published' => true,
        ]);

        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonPath('data.hero.name', 'Популярный')
            ->assertJsonStructure(['data' => ['sections', 'featured', 'new_movies']]);

        $this->withHeaders(['CF-IPCountry' => 'KZ'])->getJson('/api/v1/countries/detect')
            ->assertOk()
            ->assertJsonPath('data.code', 'KZ')
            ->assertJsonPath('data.source', 'ip');
    }

    public function test_search_ignores_cyrillic_case_and_treats_wildcards_literally(): void
    {
        $title = Title::create(['type' => 'movie', 'slug' => 'moskva', 'name' => 'Москва слезам не верит', 'is_published' => true]);
        $percent = Title::create(['type' => 'movie', 'slug' => 'percent', 'name' => '100% любовь', 'is_published' => true]);

        $this->getJson('/api/v1/search?q='.urlencode('мОСКВА'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $title->id);
        $this->getJson('/api/v1/search?q='.urlencode('0% л'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $percent->id);
        $this->getJson('/api/v1/search?q='.urlencode('М%а'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_home_orders_new_and_popular_movies_differently(): void
    {
        Title::create(['type' => 'movie', 'slug' => 'old-hit', 'name' => 'Хит', 'popularity' => 90, 'release_date' => '1980-01-01', 'is_published' => true]);
        Title::create(['type' => 'movie', 'slug' => 'fresh', 'name' => 'Свежий', 'popularity' => 10, 'release_date' => '2026-01-01', 'is_published' => true]);

        $sections = collect($this->getJson('/api/v1/home')->assertOk()->json('data.sections'))->keyBy('title');

        $this->assertSame('Свежий', $sections['Новинки']['items'][0]['name']);
        $this->assertSame('Хит', $sections['Фильмы']['items'][0]['name']);
    }

    public function test_validation_and_not_found_use_envelope(): void
    {
        $this->getJson('/api/v1/search?q=x')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'VALIDATION_ERROR');

        $this->getJson('/api/v1/titles/999')
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'NOT_FOUND');
    }

    public function test_search_pages_do_not_repeat_titles(): void
    {
        foreach (range(1, 25) as $number) {
            Title::create(['type' => 'movie', 'slug' => "film-{$number}", 'name' => "Фильм {$number}", 'is_published' => true]);
        }
        $page = fn (int $number) => $this->getJson('/api/v1/search?q='.urlencode('фильм')."&page={$number}")
            ->assertOk()->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.total', 25)->json('data.*.id');

        $this->assertCount(25, array_unique([...$page(1), ...$page(2)]));
    }

    public function test_watch_options_include_language_names(): void
    {
        $title = Title::create(['type' => 'movie', 'slug' => 'film', 'name' => 'Фильм', 'is_published' => true]);
        $provider = Provider::create(['name' => 'Партнёр', 'slug' => 'partner']);
        VideoSource::create([
            'title_id' => $title->id, 'provider_id' => $provider->id, 'mode' => 'EXTERNAL', 'url' => 'https://example.com/film',
            'audio_languages' => ['ru', 'xx'], 'legal_basis' => 'Договор № 12',
        ]);

        $this->getJson("/api/v1/titles/{$title->id}/watch-options")->assertOk()
            ->assertJsonPath('data.current.audio_languages', [['code' => 'ru', 'name' => 'Русский'], ['code' => 'xx', 'name' => 'XX']])
            ->assertJsonPath('data.current.subtitle_languages', [])
            // Contract details are for the admin panel only.
            ->assertJsonMissingPath('data.current.legal_basis')
            ->assertJsonMissingPath('data.options.0.legal_basis');
    }
}
