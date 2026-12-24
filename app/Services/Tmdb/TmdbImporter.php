<?php

namespace App\Services\Tmdb;

use App\Domain\Video\VideoMode;
use App\Models\Genre;
use App\Models\Provider;
use App\Models\Title;
use App\Models\VideoSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TmdbImporter
{
    private const ANIMATION = 16;

    public function __construct(private readonly TmdbClient $client) {}

    /**
     * Existing titles keep their slug, publication state and any text an editor may have changed.
     */
    public function import(int $tmdbId, string $type = 'movie', bool $publish = false): Title
    {
        $type = $type === 'movie' ? 'movie' : 'series';
        $payload = $this->client->title($tmdbId, $type);
        $seasons = $type === 'series' ? $this->fetchSeasons($tmdbId, $payload['seasons'] ?? []) : [];

        return DB::transaction(function () use ($tmdbId, $type, $publish, $payload, $seasons): Title {
            $title = Title::firstOrNew(['tmdb_id' => $tmdbId, 'type' => $type]);
            $name = $payload['title'] ?? $payload['name'] ?? 'Untitled';
            $release = $payload['release_date'] ?? $payload['first_air_date'] ?? null;

            $title->fill([
                'slug' => $title->slug ?: $this->uniqueSlug(Str::slug($name) ?: 'title-'.$tmdbId, $tmdbId, $type),
                'name' => $title->name ?: $name,
                'original_name' => $payload['original_title'] ?? $payload['original_name'] ?? $name,
                'description' => $title->description ?: ($payload['overview'] ?? null),
                'age_rating' => $title->age_rating ?: $this->ageRating($payload),
                'release_date' => $release ?: null,
                'release_year' => $release ? (int) substr($release, 0, 4) : null,
                'rating' => $payload['vote_average'] ?? 0,
                'popularity' => (int) round($payload['popularity'] ?? 0),
                'runtime_minutes' => ($payload['runtime'] ?? null) ?: ($payload['episode_run_time'][0] ?? null),
                'poster_url' => $this->client->imageUrl($payload['poster_path'] ?? null),
                'backdrop_url' => $this->client->imageUrl($payload['backdrop_path'] ?? null, 'w1280'),
                'country_code' => $payload['origin_country'][0] ?? $payload['production_countries'][0]['iso_3166_1'] ?? null,
                'status' => $payload['status'] ?? null,
                'source_updated_at' => now(),
                'imported_at' => now(),
                'is_published' => $publish || $title->is_published,
            ])->save();

            $this->syncGenres($title, $payload);
            $this->syncCredits($title, $payload['credits']['cast'] ?? []);
            $this->syncTrailer($title, $payload['videos']['results'] ?? []);
            $this->syncSeasons($title, $seasons);

            return $title->fresh(['genres', 'credits', 'seasons.episodes']);
        });
    }

    private function uniqueSlug(string $slug, int $tmdbId, string $type): string
    {
        foreach ([$slug, "{$slug}-{$tmdbId}"] as $candidate) {
            if (! Title::query()->where('slug', $candidate)->exists()) {
                return $candidate;
            }
        }

        return "{$slug}-{$type}-{$tmdbId}";
    }

    private function ageRating(array $payload): ?string
    {
        $ratings = collect($payload['release_dates']['results'] ?? [])
            ->mapWithKeys(fn (array $country) => [
                $country['iso_3166_1'] ?? '' => collect($country['release_dates'] ?? [])->pluck('certification')->first(fn ($value) => filled($value)),
            ])
            ->union(collect($payload['content_ratings']['results'] ?? [])->pluck('rating', 'iso_3166_1'));

        // Other countries use scales that mean nothing to the audience.
        foreach (['RU', 'KZ', 'BY', 'US'] as $country) {
            if (filled($ratings[$country] ?? null)) {
                return $ratings[$country];
            }
        }

        return null;
    }

    private function syncGenres(Title $title, array $payload): void
    {
        $ids = collect($payload['genres'] ?? [])
            ->filter(fn (array $genre) => filled($genre['id'] ?? null) && filled($genre['name'] ?? null))
            ->map(fn (array $genre) => $this->genre((int) $genre['id'], Str::ucfirst($genre['name']))->id);

        // TMDB has no anime genre: it is Japanese animation.
        if (($payload['original_language'] ?? null) === 'ja' && collect($payload['genres'] ?? [])->contains('id', self::ANIMATION)) {
            $ids->push(Genre::firstOrCreate(['slug' => 'anime'], ['name' => 'Аниме'])->id);
        }

        $title->genres()->sync($ids->unique()->all());
    }

    private function genre(int $tmdbId, string $name): Genre
    {
        if ($genre = Genre::firstWhere('tmdb_id', $tmdbId)) {
            return $genre;
        }

        // Adopt a genre that was created by hand or by the seeder.
        $slug = $tmdbId === self::ANIMATION ? 'multfilm' : (Str::slug($name) ?: 'genre-'.$tmdbId);
        $genre = Genre::whereNull('tmdb_id')->where(fn ($query) => $query->where('name', $name)->orWhere('slug', $slug))->first();
        if ($genre) {
            $genre->update(['tmdb_id' => $tmdbId]);

            return $genre;
        }

        return Genre::create([
            'tmdb_id' => $tmdbId,
            'name' => $name,
            'slug' => Genre::where('slug', $slug)->exists() ? "{$slug}-{$tmdbId}" : $slug,
        ]);
    }

    private function syncCredits(Title $title, array $cast): void
    {
        $title->credits()->delete();
        foreach (array_slice($cast, 0, 12) as $index => $person) {
            if (blank($person['name'] ?? null)) {
                continue;
            }
            $title->credits()->create([
                'name' => $person['name'],
                'character' => $person['character'] ?? null,
                'position' => $index,
            ]);
        }
    }

    private function syncTrailer(Title $title, array $videos): void
    {
        $trailer = collect($videos)->first(fn (array $video) => ($video['site'] ?? null) === 'YouTube'
            && in_array($video['type'] ?? null, ['Trailer', 'Teaser'], true)
            && filled($video['key'] ?? null));

        if (! $trailer) {
            return;
        }

        $provider = Provider::firstOrCreate(
            ['slug' => 'tmdb-trailer'],
            ['name' => 'TMDB Trailer', 'homepage_url' => 'https://www.themoviedb.org', 'integration_type' => 'trailer', 'is_active' => true],
        );

        $source = VideoSource::firstOrNew(
            ['title_id' => $title->id, 'episode_id' => null, 'provider_id' => $provider->id, 'mode' => VideoMode::Trailer],
            // Defaults for a new trailer only: an editor may have disabled or restricted an existing one.
            ['priority' => 90, 'is_active' => true],
        );
        $source->fill(['url' => 'https://www.youtube.com/watch?v='.$trailer['key'], 'last_checked_at' => now()])->save();
    }

    /**
     * @return array<int, array> season payloads by number, without specials
     */
    private function fetchSeasons(int $tmdbId, array $seasons): array
    {
        $result = [];
        foreach ($seasons as $season) {
            $number = (int) ($season['season_number'] ?? 0);
            if ($number > 0) {
                $result[$number] = array_filter($this->client->season($tmdbId, $number), filled(...)) + $season;
            }
        }

        return $result;
    }

    private function syncSeasons(Title $title, array $seasons): void
    {
        foreach ($seasons as $number => $details) {
            $model = $title->seasons()->updateOrCreate(
                ['number' => $number],
                [
                    'tmdb_id' => $details['id'] ?? null,
                    'name' => $details['name'] ?? 'Сезон '.$number,
                    'description' => $details['overview'] ?? null,
                    'poster_url' => $this->client->imageUrl($details['poster_path'] ?? null),
                    'air_date' => $details['air_date'] ?? null,
                ]
            );
            foreach ($details['episodes'] ?? [] as $episode) {
                $episodeNumber = (int) ($episode['episode_number'] ?? 0);
                if ($episodeNumber < 1) {
                    continue;
                }
                $model->episodes()->updateOrCreate(
                    ['number' => $episodeNumber],
                    [
                        'tmdb_id' => $episode['id'] ?? null,
                        'name' => ($episode['name'] ?? null) ?: 'Серия '.$episodeNumber,
                        'description' => $episode['overview'] ?? null,
                        'runtime_minutes' => $episode['runtime'] ?? null,
                        'still_url' => $this->client->imageUrl($episode['still_path'] ?? null),
                        'air_date' => ($episode['air_date'] ?? null) ?: null,
                    ]
                );
            }
        }
    }
}
