<?php

/*
 | Asistentul AI de pe site. Valorile de aici sunt implicite; cele editabile din panou („Asistent AI → Setări”)
 | stau în `settings` cu prefixul `chat.` și au prioritate (vezi App\Domain\Chat\ChatSettings).
 | Cheia furnizorului extern vine DOAR din .env (ANTHROPIC_API_KEY) — nu se salvează în baza de date.
 */
return [
    'enabled' => (bool) env('CHAT_ENABLED', true),

    // local = fără rețea (răspuns extractiv din conținutul publicat + întrebări aprobate); anthropic = API extern cu fallback local
    'provider' => env('CHAT_PROVIDER', 'local'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'version' => env('ANTHROPIC_VERSION', '2026-10-21'),
        'model' => env('CHAT_ANTHROPIC_MODEL', 'claude-opus-5-6'),
        'effort' => env('CHAT_ANTHROPIC_EFFORT', 'low'),
        'max_tokens' => (int) env('CHAT_ANTHROPIC_MAX_TOKENS', 2000),
        'timeout' => (int) env('CHAT_ANTHROPIC_TIMEOUT', 20),
        'connect_timeout' => (int) env('CHAT_ANTHROPIC_CONNECT_TIMEOUT', 5),
        // la refuzul modelului, API-ul reia cererea pe modelul de rezervă ales de platformă (beta)
        'server_fallback' => (bool) env('CHAT_ANTHROPIC_SERVER_FALLBACK', true),
        // USD la un milion de tokeni [intrare, ieșire] — numai pentru contorizarea costului
        'pricing' => [
            'claude-opus-5-6' => [4.00, 20.00],
            'claude-sonnet-5-6' => [2.00, 10.00],
            'claude-haiku-5-5' => [0.10, 0.50],
            'default' => [4.00, 20.00],
        ],
    ],

    'limits' => [
        'message_chars' => 1000,
        'messages_per_conversation' => 30,          // mesaje ale vizitatorului
        'conversation_cost_usd' => 0.50,
        'daily_cost_usd' => 5.00,
        'monthly_cost_usd' => 60.00,
        'rate_per_minute' => 12,                    // pe IP
        'history_turns' => 6,
        'chunks' => 4,
    ],

    'breaker' => ['failures' => 3, 'open_seconds' => 600],

    'search' => ['min_coverage' => 0.5, 'min_score' => 0.8, 'chunk_chars' => 700],

    'retention_days' => 90,

    // Produse care nu se amestecă: când întrebarea atinge `pattern`, bucățile cu titlul potrivit pe `excludes_title` nu se folosesc.
    'distinct_products' => [
        ['key' => 'tiny22', 'pattern' => '/(?<![\d,.])22(?![\d,.]\d)/u', 'excludes_title' => '/(?<!\d)23(?!\d)|Caransebe/iu'],
    ],
];
