<?php

return [
    // Folder with the owner's own video files (private site only).
    'files_path' => env('VIDEO_FILES_PATH') ?: storage_path('app/videos'),

    // Trailers play in YouTube's privacy-enhanced player.
    'trailer_host' => 'https://www.youtube-nocookie.com',

    'embed_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('VIDEO_EMBED_HOSTS', '')),
    ))),
];
