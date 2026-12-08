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

    'tv_widget' => [
        'token' => env('TV_WIDGET_TOKEN', 'philco_glass_tv_secure_token'),
    ],

    // Módulo de estudos (PWA): a nuvem é a fonte única da verdade; fora dela, /estudos redireciona para cá.
    // Botão "Atualizar" do card da Guruja: dispara a tarefa agendada do Claude (gatilho de API) que lê a
    // Guruja e envia a meta para /api/estudos/guruja/meta.
    'guruja_sync' => [
        'fire_url' => env('GURUJA_SYNC_FIRE_URL'),
        'fire_token' => env('GURUJA_SYNC_FIRE_TOKEN'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Chaves extras (outras contas), separadas por vírgula: o rodízio passa para elas quando a principal esgota a cota.
        'keys' => env('GEMINI_API_KEYS', ''),
    ],

    // Reserva do Gemini (só modelos grátis por padrão: sem crédito, 50 pedidos por dia).
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'models' => env('OPENROUTER_MODELS', 'google/gemma-4-31b-it:free,google/gemma-4-26b-a4b-it:free'),
    ],

    'estudos' => [
        // Vazio = o /estudos roda neste mesmo servidor (sem nuvem): não redireciona e lê os dados direto do banco.
        'cloud_url' => env('CLOUD_APP_URL'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL') ? rtrim(env('APP_URL'), '/') . '/auth/google/callback' : '/auth/google/callback'),
    ],

];
