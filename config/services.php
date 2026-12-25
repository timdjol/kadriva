<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tmdb' => [
        'url' => env('TMDB_BASE_URL', env('TMDB_URL', 'https://api.themoviedb.org/3')),
        'token' => env('TMDB_TOKEN'),
        'key' => env('TMDB_API_KEY'),
        'sync_pages' => (int) env('TMDB_SYNC_PAGES', 2),
        'refresh_days' => (int) env('TMDB_REFRESH_DAYS', 7),
        'auto_publish' => (bool) env('TMDB_AUTO_PUBLISH', false),
    ],

];
