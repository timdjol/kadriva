<?php

namespace App\Http\Controllers;

use App\Models\Title;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Serves the SPA shell together with metadata and plain HTML content for crawlers and browsers without JavaScript.
 */
class SiteController extends Controller
{
    public function home(): View
    {
        return view('welcome', [
            'content' => 'seo.home',
            'movies' => Title::published()->where('type', 'movie')->orderByDesc('popularity')->orderByDesc('id')->limit(12)->get(),
            'series' => Title::published()->where('type', 'series')->orderByDesc('popularity')->orderByDesc('id')->limit(12)->get(),
        ]);
    }

    public function catalog(Request $request): View
    {
        // Invalid filters are ignored here: the SPA shows its own message for them.
        $filters = Validator::make($request->query(), Title::catalogRules())->valid();
        $filters = array_intersect_key($filters, Title::catalogRules());
        $page = Title::published()->catalog($filters)->paginate(20, page: (int) ($filters['page'] ?? 1))
            ->withPath(url('/catalog'))
            ->appends(array_diff_key($filters, ['page' => true]));
        abort_if($page->currentPage() > $page->lastPage(), 404);

        $filtered = array_diff_key($filters, ['page' => true]);
        if (($filtered['sort'] ?? null) === 'popular') {
            unset($filtered['sort']);
        }
        $number = $page->currentPage();

        return view('welcome', [
            'content' => 'seo.catalog',
            'pageTitle' => 'Каталог фильмов и сериалов'.($number > 1 ? ", страница {$number}" : '').' — Kadriva',
            'description' => 'Каталог фильмов и сериалов Kadriva: жанры, рейтинги и легальные варианты просмотра.',
            'canonical' => url('/catalog').($number > 1 ? "?page={$number}" : ''),
            // Filter combinations repeat the same titles, so only the plain catalog is indexed.
            'noindex' => $filtered !== [],
            'page' => $page,
        ]);
    }

    public function title(Request $request, string $section, string $slugId): View|RedirectResponse
    {
        abort_unless(preg_match('/-(\d{1,18})$/', $slugId, $matches), 404);
        $title = Title::published()->with(['genres', 'credits', 'seasons.episodes'])->findOrFail((int) $matches[1]);

        // One address per title: an old slug or a wrong section leads to the current one.
        if ($title->path() !== "/{$section}/{$slugId}") {
            return $this->redirectTo($request, $title);
        }

        return view('welcome', [
            'content' => 'seo.title',
            'title' => $title,
            'pageTitle' => $title->name.($title->release_year ? " ({$title->release_year})" : '').' — Kadriva',
            'description' => str($title->description ?: "{$title->name}: описание, актёры и легальные варианты просмотра.")->squish()->limit(155),
            'image' => $title->backdrop_url ?: $title->poster_url,
            'schema' => $this->schema($title),
        ]);
    }

    public function titleById(Request $request, string $id): RedirectResponse
    {
        return $this->redirectTo($request, Title::published()->findOrFail((int) $id));
    }

    public function privacy(): View
    {
        $html = file_get_contents(resource_path('legal/privacy.html'));

        return view('welcome', [
            'content' => 'seo.privacy',
            'html' => $html,
            'pageTitle' => 'Политика конфиденциальности — Kadriva',
            'description' => 'Какие данные получает Kadriva, зачем они нужны и как их удалить.',
            // Square brackets mark the gaps of the draft.
            'noindex' => str_contains($html, '['),
        ]);
    }

    /**
     * Personal and search pages: they work in the SPA but must stay out of search results.
     */
    public function hidden(): View
    {
        return view('welcome', ['noindex' => true]);
    }

    public function robots(): Response
    {
        if (config('cinema.private')) {
            // Pages stay readable for crawlers so that they see the noindex header; they hold no data.
            return response("User-agent: *\nDisallow: /admin\n", 200, ['Content-Type' => 'text/plain']);
        }

        // /api stays open: search engines need it to render the SPA.
        return response("User-agent: *\nDisallow: /admin\n\nSitemap: ".url('/sitemap.xml')."\n", 200, ['Content-Type' => 'text/plain']);
    }

    public function sitemap(): Response
    {
        abort_if(config('cinema.private'), 404);
        $urls = Title::published()->orderBy('id')->get(['id', 'type', 'slug', 'updated_at'])
            ->map(fn (Title $title) => sprintf(
                '<url><loc>%s</loc><lastmod>%s</lastmod></url>',
                e(url($title->path())),
                $title->updated_at->toAtomString(),
            ))->implode('');

        return response(
            '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.e(url('/')).'</loc></url><url><loc>'.e(url('/catalog')).'</loc></url>'.$urls.'</urlset>',
            200,
            ['Content-Type' => 'application/xml'],
        );
    }

    private function redirectTo(Request $request, Title $title): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect($title->path().($query ? '?'.$query : ''), 301);
    }

    private function schema(Title $title): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $title->type === 'series' ? 'TVSeries' : 'Movie',
            'name' => $title->name,
            'alternateName' => $title->original_name !== $title->name ? $title->original_name : null,
            'url' => url($title->path()),
            'image' => $title->poster_url,
            'description' => $title->description,
            'datePublished' => $title->release_date?->toDateString() ?? ($title->release_year ? (string) $title->release_year : null),
            'contentRating' => $title->age_rating,
            'duration' => $title->type === 'movie' && $title->runtime_minutes ? "PT{$title->runtime_minutes}M" : null,
            'genre' => $title->genres->pluck('name')->all(),
            'actor' => $title->credits->map(fn ($credit) => ['@type' => 'Person', 'name' => $credit->name])->all(),
            'numberOfSeasons' => $title->type === 'series' ? $title->seasons->where('number', '>', 0)->count() : null,
        ]);
    }
}
