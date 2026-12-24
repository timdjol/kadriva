<?php

return [
    // Private site: the catalog needs a login, registration is closed, search engines are kept out.
    'private' => (bool) env('SITE_PRIVATE', true),

    // Wording required by the TMDB API terms; do not translate or shorten it.
    'tmdb_notice' => 'This product uses the TMDB API but is not endorsed or certified by TMDB.',

    'countries' => [
        'KG' => 'Кыргызстан',
        'KZ' => 'Казахстан',
        'RU' => 'Россия',
        'UZ' => 'Узбекистан',
        'BY' => 'Беларусь',
        'AM' => 'Армения',
        'AZ' => 'Азербайджан',
        'MD' => 'Молдова',
        'TJ' => 'Таджикистан',
        'TM' => 'Туркменистан',
    ],

    // Audio and subtitle languages offered for video sources.
    'languages' => [
        'ru' => 'Русский',
        'ky' => 'Кыргызский',
        'kk' => 'Казахский',
        'uz' => 'Узбекский',
        'be' => 'Белорусский',
        'hy' => 'Армянский',
        'az' => 'Азербайджанский',
        'ro' => 'Румынский',
        'tg' => 'Таджикский',
        'tk' => 'Туркменский',
        'uk' => 'Украинский',
        'en' => 'Английский',
        'ja' => 'Японский',
        'ko' => 'Корейский',
        'tr' => 'Турецкий',
    ],
];
