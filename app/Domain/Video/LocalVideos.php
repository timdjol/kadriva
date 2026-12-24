<?php

namespace App\Domain\Video;

use Illuminate\Support\Facades\File;

/**
 * The owner's own video files. They lie outside the web root and are served by VideoFileController only.
 */
class LocalVideos
{
    /** Formats that browsers play without conversion. */
    public const TYPES = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm'];

    /**
     * Shared hosting may hand out .mp4 files itself, past the sign-in check. "film.mp4.private" is not taken for
     * a video there, and plays here as film.mp4.
     */
    private const CLOSED_SUFFIX = '.private';

    /**
     * @return list<string> file names, without subfolders
     */
    public function names(): array
    {
        $folder = config('video.files_path');
        File::ensureDirectoryExists($folder);

        return collect(File::files($folder))
            ->filter(fn ($file) => $this->type($file->getFilename()) !== null)
            ->map(fn ($file) => $file->getFilename())
            ->sort()->values()->all();
    }

    public function type(string $name): ?string
    {
        return self::TYPES[strtolower(pathinfo(basename($name, self::CLOSED_SUFFIX), PATHINFO_EXTENSION))] ?? null;
    }

    /**
     * Only names from the folder listing resolve, so a stored name can never lead outside the folder.
     */
    public function path(string $name): ?string
    {
        return in_array($name, $this->names(), true) ? config('video.files_path').'/'.$name : null;
    }
}
