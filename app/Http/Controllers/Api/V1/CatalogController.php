<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Video\VideoProviderInterface;
use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\Genre;
use App\Models\Title;
use App\Services\HomePage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function home(Request $request, HomePage $home): JsonResponse
    {
        $continue = collect();
        if ($request->user()) {
            $continue = $request->user()->watchProgress()
                ->with(['title.genres', 'episode'])
                ->whereNull('completed_at')
                ->latest('last_watched_at')
                ->limit(12)
                ->get()
                ->filter(fn ($progress) => $progress->title)
                ->map(fn ($progress) => $progress->title->summary() + [
                    'progress_percent' => round($progress->position_seconds / max(1, $progress->duration_seconds) * 100),
                    'episode_id' => $progress->episode_id,
                    'episode' => $progress->episode,
                ])
                ->values();
        }

        $data = $home->data();
        if ($continue->isNotEmpty()) {
            array_unshift($data['sections'], ['title' => 'Продолжить просмотр', 'items' => $continue]);
        }

        return $this->success($data + ['continue_watching' => $continue]);
    }

    public function index(Request $request): JsonResponse
    {
        $page = Title::published()->with('genres')->catalog($request->validate(Title::catalogRules()))->paginate(20);

        return $this->success(
            collect($page->items())->map->summary(),
            ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]
        );
    }

    public function show(Title $title): JsonResponse
    {
        abort_unless($title->is_published, 404);
        $title->load(['genres', 'credits']);

        return $this->success($title->summary() + [
            'description' => $title->description,
            'overview' => $title->description,
            'original_title' => $title->original_name,
            'runtime_minutes' => $title->runtime_minutes,
            'backdrop_url' => $title->backdrop_url,
            'age_rating' => $title->age_rating,
            'rating_source' => 'TMDB',
            'actors' => $title->credits->map->only(['name', 'character']),
        ]);
    }

    public function seasons(Title $title): JsonResponse
    {
        abort_unless($title->is_published, 404);

        return $this->success($title->seasons()->with('episodes')->get());
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);
        $escaped = addcslashes($validated['q'], '\\%_');
        $page = Title::published()->with('genres')
            ->where(fn ($query) => $query
                ->where('name', 'like', "%{$escaped}%")
                ->orWhere('original_name', 'like', "%{$escaped}%")
                ->orWhereHas('credits', fn ($credits) => $credits->where('name', 'like', "%{$escaped}%")))
            ->orderByDesc('popularity')->orderByDesc('id')
            ->paginate($validated['limit'] ?? 20);

        return $this->success(
            collect($page->items())->map->summary(),
            ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]
        );
    }

    public function watchOptions(Request $request, Title $title, VideoProviderInterface $provider): JsonResponse
    {
        abort_unless($title->is_published, 404);
        $validated = $request->validate([
            'country' => ['sometimes', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'episode_id' => ['sometimes', 'integer', 'exists:episodes,id'],
        ]);
        $episodeId = $validated['episode_id'] ?? null;
        if ($episodeId && ! Episode::whereKey($episodeId)->whereHas('season', fn ($q) => $q->where('title_id', $title->id))->exists()) {
            return $this->error('INVALID_EPISODE', 'Эпизод не принадлежит этому тайтлу.', 422, ['episode_id' => ['Invalid episode.']]);
        }

        $country = $validated['country'] ?? $request->user()?->country_code ?? 'KG';
        $options = $provider->getAvailability($title, $country, $episodeId);
        $current = $options[0] ?? $provider->getPlaybackOption($title, $country, $episodeId);

        return $this->success([
            'current' => $current,
            'options' => $options ?: [$current],
        ]);
    }

    public function countries(): JsonResponse
    {
        return $this->success(collect(config('cinema.countries'))
            ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name])
            ->values());
    }

    public function detectCountry(Request $request): JsonResponse
    {
        $allowed = array_keys(config('cinema.countries'));
        $header = strtoupper((string) ($request->header('CF-IPCountry') ?: $request->header('X-Appengine-Country') ?: ''));
        $known = in_array($header, $allowed, true);

        return $this->success([
            'code' => $known ? $header : 'KG',
            'source' => $known ? 'ip' : 'default',
            'needs_confirmation' => true,
        ]);
    }

    public function genres(): JsonResponse
    {
        return $this->success(Genre::query()->orderBy('name')->get(['id', 'name', 'slug']));
    }
}
