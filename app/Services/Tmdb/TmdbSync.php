<?php

namespace App\Services\Tmdb;

use App\Jobs\ImportTmdbTitle;
use App\Models\Title;
use App\Models\TmdbImport;

final class TmdbSync
{
    public function __construct(private readonly TmdbClient $client) {}

    /**
     * Queue trending and popular titles that are new or were not refreshed recently.
     *
     * @param  list<string>  $types
     * @return int number of queued titles
     */
    public function queuePopular(int $pages, bool $publish = false, array $types = ['movie', 'series']): int
    {
        $queued = 0;
        foreach ($types as $type) {
            $ids = $this->client->trendingIds($type);
            for ($page = 1; $page <= $pages; $page++) {
                $ids = [...$ids, ...$this->client->popularIds($type, $page)];
            }
            $ids = array_values(array_unique($ids));

            $fresh = Title::query()->where('type', $type)->whereIn('tmdb_id', $ids)
                ->where('imported_at', '>', now()->subDays((int) config('services.tmdb.refresh_days')))
                ->pluck('tmdb_id')->map(fn ($id) => (int) $id)->all();

            foreach (array_diff($ids, $fresh) as $id) {
                $queued += (int) $this->queue($id, $type, $publish);
            }
        }

        return $queued;
    }

    /**
     * Returns false when the same title is already waiting or being imported.
     */
    public function queue(int $tmdbId, string $type, bool $publish = false): bool
    {
        $import = TmdbImport::firstOrNew(['tmdb_id' => $tmdbId, 'type' => $type]);
        if ($import->isInProgress()) {
            return false;
        }

        $import->fill(['status' => TmdbImport::QUEUED, 'publish' => $publish, 'error' => null, 'finished_at' => null]);
        $import->updated_at = now();
        $import->save();
        ImportTmdbTitle::dispatch($import);

        return true;
    }
}
