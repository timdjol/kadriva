<?php

namespace App\Domain\Video;

enum VideoMode: string
{
    case Direct = 'DIRECT';
    /** A file from the owner's disk; the player receives it as DIRECT. */
    case File = 'FILE';
    case Embed = 'EMBED';
    case External = 'EXTERNAL';
    case Trailer = 'TRAILER';
    case Unavailable = 'UNAVAILABLE';

    /**
     * Modes an editor or administrator can add; the rest are computed.
     *
     * @return list<self>
     */
    public static function sources(): array
    {
        return [self::File, self::Direct, self::Embed, self::External, self::Trailer];
    }

    /**
     * Playing third-party video on our own pages needs a documented right to do so.
     */
    public function requiresPermission(): bool
    {
        return in_array($this, [self::Direct, self::Embed], true);
    }

    public function adminOnly(): bool
    {
        return $this === self::File || $this->requiresPermission();
    }

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Прямое видео (HLS/MP4)',
            self::File => 'Файл с диска',
            self::Embed => 'Встроенный плеер',
            self::External => 'Внешняя ссылка',
            self::Trailer => 'Трейлер',
            self::Unavailable => 'Недоступно',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::File, self::Direct, self::Embed => 1,
            self::External => 2,
            self::Trailer => 3,
            self::Unavailable => 4,
        };
    }
}
