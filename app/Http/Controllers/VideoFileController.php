<?php

namespace App\Http\Controllers;

use App\Domain\Video\LocalVideos;
use App\Domain\Video\VideoMode;
use App\Models\VideoSource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Plays the owner's own files to signed-in users of a private site.
 */
class VideoFileController extends Controller
{
    private const CHUNK = 8 * 1024 * 1024;

    public function __invoke(Request $request, VideoSource $source, LocalVideos $videos): BinaryFileResponse
    {
        abort_unless(config('cinema.private') && $request->user(), 403);
        abort_unless($source->mode === VideoMode::File && $source->is_active && $source->title->is_published, 404);
        $path = $videos->path($source->url) ?? abort(404);

        // Browsers ask for "everything from here on". Answering in pieces keeps a film from occupying a PHP process
        // for hours; the browser requests the next piece itself.
        if (preg_match('/^bytes=(\d{1,15})-(\d{0,15})$/', (string) $request->header('Range'), $range)) {
            $last = $range[1] + self::CHUNK - 1;
            $end = $range[2] === '' ? $last : min($last, (int) $range[2]);
            $request->headers->set('Range', "bytes={$range[1]}-{$end}");
        }

        $type = LocalVideos::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))];

        return (new BinaryFileResponse($path, 200, ['Content-Type' => $type], public: false))->setPrivate();
    }
}
