<?php

namespace App\Domain\Video\Concerns;

use App\Domain\Video\VideoMode;
use App\Domain\Video\VideoOption;
use App\Models\Title;
use App\Models\VideoSource;
use Illuminate\Support\Collection;

trait ReadsVideoSources
{
    /**
     * @param  list<VideoMode>  $modes
     * @return Collection<int, VideoSource>
     */
    protected function sourcesFor(Title $content, string $country, ?int $episodeId, array $modes): Collection
    {
        return VideoSource::query()
            ->with('provider')
            ->where('title_id', $content->id)
            // A trailer belongs to the whole series, so it is offered for every episode; other sources are episode-specific.
            ->where(fn ($query) => $query->where('episode_id', $episodeId)
                ->orWhere(fn ($trailer) => $trailer->whereNull('episode_id')->where('mode', VideoMode::Trailer)))
            ->where('is_active', true)
            ->whereIn('mode', $modes)
            ->whereHas('provider', fn ($query) => $query->where('is_active', true))
            ->get()
            ->filter(fn (VideoSource $source) => empty($source->countries)
                || in_array(strtoupper($country), $source->countries, true))
            ->filter(fn (VideoSource $source) => ! in_array($source->mode, [VideoMode::Direct, VideoMode::Embed], true)
                || filled($source->legal_basis))
            // Own files must never be offered to the public.
            ->reject(fn (VideoSource $source) => $source->mode === VideoMode::File && ! config('cinema.private'))
            ->sortBy(fn (VideoSource $source) => sprintf('%02d-%d-%05d', $source->mode->rank(), $source->episode_id === $episodeId ? 0 : 1, $source->priority))
            ->values();
    }

    protected function optionFrom(VideoSource $source): VideoOption
    {
        return new VideoOption(
            $source->mode === VideoMode::File ? VideoMode::Direct : $source->mode,
            $source->mode === VideoMode::File ? "/media/{$source->id}" : $source->url,
            $source->provider?->name,
            $source->audio_languages ?? [],
            $source->subtitle_languages ?? [],
        );
    }
}
