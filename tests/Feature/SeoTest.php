<?php

namespace Tests\Feature;

use App\Models\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function title(array $data = []): Title
    {
        return Title::create($data + [
            'type' => 'movie', 'slug' => 'film', 'name' => 'Фильм', 'description' => 'Описание фильма', 'release_year' => 2026, 'is_published' => true,
        ]);
    }

    public function test_title_page_has_content_without_javascript(): void
    {
        $title = $this->title(['type' => 'series', 'name' => 'Сериал </script><b>x</b>', 'poster_url' => 'https://image.tmdb.org/t/p/w500/a.jpg']);
        $title->credits()->create(['name' => 'Вера Алентова', 'position' => 0]);
        $title->seasons()->create(['number' => 1])->episodes()->create(['number' => 1, 'name' => 'Первая серия']);

        $html = $this->get($title->path())->assertOk()
            ->assertSee('Описание фильма')->assertSee('Вера Алентова')->assertSee('Первая серия')->assertSee('Сезон 1')
            ->assertSee('<link rel="canonical" href="'.url($title->path()).'">', false)
            ->assertDontSee('</script><b>', false)
            ->assertDontSee('noindex')
            ->getContent();

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
        $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('TVSeries', $schema['@type']);
        $this->assertSame($title->name, $schema['name']);
    }

    public function test_outdated_addresses_redirect_to_the_current_one(): void
    {
        $title = $this->title();

        $this->get("/movies/old-slug-{$title->id}?utm_source=x")->assertStatus(301)->assertRedirect("/movies/film-{$title->id}?utm_source=x");
        $this->get("/series/film-{$title->id}")->assertStatus(301)->assertRedirect($title->path());
        $this->get("/titles/{$title->id}")->assertStatus(301)->assertRedirect($title->path());
    }

    public function test_missing_pages_return_404_with_the_site_shell(): void
    {
        $draft = $this->title(['is_published' => false]);

        foreach (['/nothing', '/movies/none-999', '/movies/none', '/titles/999', $draft->path(), '/titles/'.$draft->id, '/catalog?page=9'] as $path) {
            $this->get($path)->assertNotFound()->assertSee('id="app"', false)->assertSee('noindex')->assertDontSee('Описание фильма');
        }
        $this->getJson('/api/v1/nothing')->assertNotFound()->assertJsonPath('errors.0.code', 'NOT_FOUND');
        $this->get('/admin/nothing')->assertNotFound()->assertDontSee('id="app"', false);
    }

    public function test_catalog_is_paged_and_filters_are_not_indexed(): void
    {
        foreach (range(1, 21) as $number) {
            $this->title(['slug' => "film-{$number}", 'name' => "Фильм {$number}."]);
        }

        $this->get('/catalog')->assertOk()->assertSee('Фильм 21.')->assertDontSee('Фильм 1.')->assertSee('catalog?page=2')->assertDontSee('noindex');
        $this->get('/catalog?page=2')->assertOk()->assertSee('Фильм 1.')
            ->assertSee('<link rel="canonical" href="'.url('/catalog').'?page=2">', false);
        $this->get('/catalog?type=series')->assertOk()->assertSee('noindex')->assertDontSee('Фильм 21.');
        $this->get('/catalog?type=wrong&page=x&genre[]=1')->assertOk()->assertSee('Фильм 21.');
    }

    public function test_robots_sitemap_and_private_pages(): void
    {
        $title = $this->title();
        $draft = $this->title(['slug' => 'draft', 'is_published' => false]);

        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'))->assertDontSee('/api');
        $this->get('/sitemap.xml')->assertOk()->assertSee(url($title->path()))->assertSee(url('/catalog'))->assertDontSee($draft->path());
        foreach (['/search?q=x', '/favorites', '/account', '/reset-password/token'] as $path) {
            $this->get($path)->assertOk()->assertSee('noindex');
        }
        $this->get('/')->assertOk()->assertSee($title->path())->assertSee('not endorsed or certified by TMDB');
    }

    public function test_privacy_policy_is_public_and_its_draft_is_not_indexed(): void
    {
        $draft = str_contains(file_get_contents(resource_path('legal/privacy.html')), '[');

        $page = $this->get('/privacy')->assertOk()->assertSee('Политика конфиденциальности')->assertSee('YouTube');
        $draft ? $page->assertSee('noindex') : $page->assertDontSee('noindex');
    }
}
