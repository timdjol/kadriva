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
     * @return list<string> file names, without subfolders
     */
    public function names(): array
    {
        $folder = config('video.files_path');
        File::ensureDirectoryExists($folder);

        return collect(File::files($folder))
            ->filter(fn ($file) => isset(self::TYPES[strtolower($file->getExtension())]))
            ->map(fn ($file) => $file->getFilename())
            ->sort()->values()->all();
    }

    /**
     * Only names from the folder listing resolve, so a stored name can never lead outside the folder.
     */
    public function path(string $name): ?string
    {
        return in_array($name, $this->names(), true) ? config('video.files_path').'/'.$name : null;
    }
}
