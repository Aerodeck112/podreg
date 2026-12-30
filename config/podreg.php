<?php

return [
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0-dev',

    // Română la rădăcină; celelalte limbi cu prefix. O limbă apare public doar pentru entitățile publicate în ea.
    'locales' => [
        'ro' => ['prefix' => '', 'hreflang' => 'ro', 'name' => 'Română', 'og' => 'ro_RO'],
        'en' => ['prefix' => 'en', 'hreflang' => 'en', 'name' => 'English', 'og' => 'en_GB'],
        'fr' => ['prefix' => 'fr', 'hreflang' => 'fr', 'name' => 'Français', 'og' => 'fr_FR'],
        'bg' => ['prefix' => 'bg', 'hreflang' => 'bg', 'name' => 'Български', 'og' => 'bg_BG'],
    ],
    'default_locale' => 'ro',
    'display_timezone' => 'Europe/Bucharest', // DB păstrează UTC; afișarea și campaniile folosesc ora României
    'future_locales' => ['de-AT', 'sr-Latn-RS'], // pregătite, neactive

    'company' => [
        'phone' => '+40752675675',
        'phone_display' => '+40 752 675 675',
        'locality' => 'Răstolița',
        'county' => 'Mureș',
        'country' => 'RO',
    ],

    'pricing' => [
        // Tarif generic (configurator pe m²): NU e public. Valorile reale stau în `settings`:
        //   pricing.generic_rate_minor, pricing.generic_currency, pricing.generic_vat_mode, pricing.generic_confirmed
        'generic_min_sqm' => 10,
        'generic_max_sqm' => 300,
        'generic_default_sqm' => 60,
        // Fallback istoric 375 EUR/m² — numai pentru teste automate; nu se activează comercial.
        'generic_test_mode' => (bool) env('PODREG_PRICING_TEST_MODE', false),
        'generic_test_rate_minor' => 37500,
        'generic_test_currency' => 'EUR',
        'default_vat_rate_bp' => null, // cota TVA se configurează în setări; nu presupunem
    ],

    'scoring' => [
        'weights' => [
            'land_confirmed' => 2,
            'has_project_or_sketch' => 2,
            'timeline_under_90_days' => 2,
            'budget_compatible' => 2,
            'wants_call' => 1,
        ],
        'bands' => ['priority' => 6, 'normal' => 3], // >=6 prioritar, >=3 normal, altfel explorare
    ],

    'outbox' => [
        'max_attempts' => 6,
        'backoff_minutes' => [1, 5, 15, 60, 180, 720],
        'batch' => 20,
    ],

    'legacy_api' => [
        // Adaptor compatibil cu vechiul /api/leads.php (WordPress → CRM), server–server.
        'enabled' => (bool) env('PODREG_LEGACY_API_ENABLED', false),
    ],

    'reference_prefix' => 'POD',
];
