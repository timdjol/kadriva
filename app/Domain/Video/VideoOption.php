<?php

namespace App\Domain\Video;

use JsonSerializable;

final readonly class VideoOption implements JsonSerializable
{
    public function __construct(
        public VideoMode $mode,
        public ?string $url = null,
        public ?string $provider = null,
        public array $audioLanguages = [],
        public array $subtitleLanguages = [],
    ) {}

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, name: string}>
     */
    private static function languages(array $codes): array
    {
        return array_map(fn (string $code) => [
            'code' => $code,
            'name' => config('cinema.languages')[$code] ?? strtoupper($code),
        ], array_values($codes));
    }

    /**
     * YouTube's own player in its privacy-enhanced mode. Its host is always allowed in the CSP, unlike VIDEO_EMBED_HOSTS.
     */
    private function youTubeEmbed(): ?string
    {
        $host = preg_replace('/^(www|m)\./', '', strtolower((string) parse_url((string) $this->url, PHP_URL_HOST)));
        $path = trim((string) parse_url((string) $this->url, PHP_URL_PATH), '/');
        parse_str((string) parse_url((string) $this->url, PHP_URL_QUERY), $query);

        $id = match (true) {
            $host === 'youtu.be' => $path,
            $host === 'youtube.com' && $path === 'watch' => $query['v'] ?? null,
            $host === 'youtube.com' => preg_replace('~^(embed|shorts)/~', '', $path),
            default => null,
        };

        return is_string($id) && preg_match('/^[\w-]{11}$/', $id) ? config('video.trailer_host').'/embed/'.$id : null;
    }

    public function jsonSerialize(): array
    {
        return [
            'mode' => $this->mode->value,
            'url' => $this->url,
            'embed_url' => $this->mode === VideoMode::Trailer ? $this->youTubeEmbed() : null,
            'provider' => $this->provider,
            'audio_languages' => self::languages($this->audioLanguages),
            'subtitle_languages' => self::languages($this->subtitleLanguages),
        ];
    }
}
