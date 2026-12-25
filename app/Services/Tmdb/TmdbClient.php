<?php

namespace App\Services\Tmdb;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class TmdbClient
{
    public static function isConfigured(): bool
    {
        return filled(config('services.tmdb.token')) || filled(config('services.tmdb.key'));
    }

    /**
     * Details with credits, videos and age ratings in one response.
     */
    public function title(int $tmdbId, string $type = 'movie'): array
    {
        $path = $this->pathType($type);

        return $this->localized("{$path}/{$tmdbId}", [$path === 'tv' ? 'name' : 'title', 'overview', 'poster_path', 'backdrop_path'], [
            'append_to_response' => 'credits,videos,'.($path === 'tv' ? 'content_ratings' : 'release_dates'),
            'include_video_language' => 'ru,en,null',
        ]);
    }

    public function season(int $tmdbId, int $seasonNumber): array
    {
        return $this->localized("tv/{$tmdbId}/season/{$seasonNumber}", ['name', 'overview']);
    }

    /**
     * @return list<int>
     */
    public function popularIds(string $type, int $page = 1): array
    {
        return $this->ids($this->pathType($type).'/popular', ['language' => 'ru-RU', 'page' => $page]);
    }

    /**
     * @return list<int>
     */
    public function trendingIds(string $type): array
    {
        return $this->ids('trending/'.$this->pathType($type).'/week', ['language' => 'ru-RU']);
    }

    public function imageUrl(?string $path, string $size = 'w500'): ?string
    {
        if (blank($path)) {
            return null;
        }

        return 'https://image.tmdb.org/t/p/'.$size.$path;
    }

    private function ids(string $path, array $query): array
    {
        return collect($this->get($path, $query)['results'] ?? [])
            ->reject(fn (array $item) => $item['adult'] ?? false)
            ->pluck('id')->filter()->map(fn ($id) => (int) $id)->values()->all();
    }

    private function localized(string $path, array $fields, array $query = []): array
    {
        $russian = $this->get($path, ['language' => 'ru-RU'] + $query);
        $missing = array_filter($fields, fn (string $field) => blank($russian[$field] ?? null));

        if ($missing !== []) {
            $english = $this->get($path, ['language' => 'en-US'] + $query);
            foreach ($missing as $field) {
                $russian[$field] = $english[$field] ?? null;
            }
        }

        return $russian;
    }

    private function pathType(string $type): string
    {
        $type = $type === 'series' ? 'tv' : $type;
        if (! in_array($type, ['movie', 'tv'], true)) {
            throw new RuntimeException('Unsupported TMDB title type.');
        }

        return $type;
    }

    private function get(string $path, array $query): array
    {
        try {
            return $this->request()->get($path, $query)->throw()->json() ?? [];
        } catch (ConnectionException) {
            // The original message contains the full URL including api_key; it must not reach logs or the admin panel.
            throw new RuntimeException('Нет связи с TMDB: '.$path);
        }
    }

    private function request(): PendingRequest
    {
        $token = config('services.tmdb.token');
        $key = config('services.tmdb.key');

        if (! self::isConfigured()) {
            throw new RuntimeException('TMDB credentials are not configured.');
        }

        $base = rtrim((string) config('services.tmdb.url'), '/');
        if (! str_ends_with($base, '/3')) {
            $base .= '/3';
        }

        return Http::baseUrl($base)
            ->acceptJson()
            ->when($token, fn (PendingRequest $request) => $request->withToken($token))
            ->when(! $token && $key, fn (PendingRequest $request) => $request->withQueryParameters(['api_key' => $key]))
            ->timeout(10)
            ->retry(3, $this->retryDelay(...), fn (Throwable $exception) => $exception instanceof ConnectionException
                || ($exception instanceof RequestException
                    && ($exception->response->status() === 429 || $exception->response->serverError())));
    }

    private function retryDelay(int $attempt, Throwable $exception): int
    {
        $retryAfter = $exception instanceof RequestException ? (int) $exception->response->header('Retry-After') : 0;

        return $retryAfter > 0 ? min($retryAfter, 30) * 1000 : 500 * 2 ** ($attempt - 1);
    }
}
