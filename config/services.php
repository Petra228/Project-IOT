<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'thingspeak' => [
        'base_url' => env('THINGSPEAK_BASE_URL', 'https://api.thingspeak.com'),
        'ca_bundle' => env('THINGSPEAK_CA_BUNDLE'),
        'channel_id' => env('THINGSPEAK_CHANNEL_ID'),
        'read_api_key' => env('THINGSPEAK_READ_API_KEY'),
    ],

    'talkback' => [
        'app_id' => env('TALKBACK_APP_ID'),
        'api_key' => env('TALKBACK_API_KEY'),
    ],

];
