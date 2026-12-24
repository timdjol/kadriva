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

    public function jsonSerialize(): array
    {
        return [
            'mode' => $this->mode->value,
            'url' => $this->url,
            'provider' => $this->provider,
            'audio_languages' => self::languages($this->audioLanguages),
            'subtitle_languages' => self::languages($this->subtitleLanguages),
        ];
    }
}
