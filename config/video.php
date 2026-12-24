<?php

return [
    // Trailers play in YouTube's privacy-enhanced player.
    'trailer_host' => 'https://www.youtube-nocookie.com',

    'embed_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('VIDEO_EMBED_HOSTS', '')),
    ))),
];
