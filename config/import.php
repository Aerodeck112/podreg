<?php

/*
 * Configurarea modulului de migrare (WordPress public + CRM v0.3.1).
 * Doar cereri GET, un singur fir, pauză între cereri, fără date personale în User-Agent.
 */
return [
    'base_url' => env('IMPORT_BASE_URL', 'https://podreg.ro/'),
    'user_agent' => env('IMPORT_USER_AGENT', 'PodregMigrationBot/1.0'),
    'delay_ms' => (int) env('IMPORT_DELAY_MS', 1100), // ≥ 1 s între cereri
    'timeout' => (int) env('IMPORT_TIMEOUT', 40),
    'max_redirects' => 5,
    // Pachetul CA al proxy-ului/mediului (nu dezactivăm niciodată verificarea TLS).
    'ca_bundle' => env('IMPORT_CA_BUNDLE', env('CURL_CA_BUNDLE') ?: null),

    'storage_root' => env('IMPORT_STORAGE_ROOT', storage_path('app/import')),
    'csv_path' => database_path('fixtures/legacy/URL-uri-Podreg.csv'),
    'media_disk' => 'public',
    'media_dir' => 'media/import',
    'variant_widths' => [480, 960, 1600],
    'max_media_bytes' => 80 * 1024 * 1024,

    'locales' => ['ro' => '', 'en' => 'en'], // limbă => prefix de cale pe site-ul vechi (TranslatePress)

    // URL-uri cerute explicit de mandat §3.1 (verificate la fiecare discover).
    'mandate_paths' => [
        '/', '/cabane-case-lemn/', '/casute-de-lemn/', '/scari-interioare-lemn/', '/terase-foisoare/', '/proces/', '/servicii/',
        '/despre-noi/', '/contact/', '/configurator-cabane-lemn/', '/en/', '/cabana-comandau/', '/tiny-house-23/',
    ],

    'sitemap_candidates' => ['/wp-sitemap.xml', '/sitemap.xml', '/sitemap_index.xml', '/page-sitemap.xml'],

    // Tipuri REST publice interogate (numai dacă /wp-json/wp/v2/types le expune).
    'rest_types' => ['pages', 'posts', 'media', 'categories', 'tags', 'product', 'cpt_portfolio', 'cpt_services', 'cpt_team', 'cpt_testimonials', 'cpt_layouts'],

    // Categorii de catalog cunoscute (slug WP => tip construcție implicit pentru copii).
    'categories' => [
        'cabane-case-lemn' => 'cabin',
        'casute-de-lemn' => 'garden_house',
        'scari-interioare-lemn' => 'stairs',
        'terase-foisoare' => 'terrace',
    ],

    // Euristici pe slug pentru tipul construcției (prima potrivire câștigă). Stadiul livrării NU se deduce din slug.
    'construction_patterns' => [
        'tiny-house' => 'tiny_house',
        'observator' => 'observatory',
        'carport' => 'carport',
        'foisor' => 'gazebo',
        'terasa' => 'terrace',
        'scara' => 'stairs',
        'scari' => 'stairs',
        'casuta' => 'garden_house',
        'casa' => 'house',
        'cabana' => 'cabin',
    ],
    // Categoria pentru modelele aflate la rădăcină, după tipul construcției (dacă meniul nu o indică).
    'category_for_type' => [
        'cabin' => 'cabane-case-lemn', 'house' => 'cabane-case-lemn', 'tiny_house' => 'casute-de-lemn', 'garden_house' => 'casute-de-lemn',
        'observatory' => 'casute-de-lemn', 'stairs' => 'scari-interioare-lemn', 'terrace' => 'terase-foisoare', 'gazebo' => 'terase-foisoare', 'carport' => 'terase-foisoare',
    ],
    // Importul nu poate ști dacă o pagină descrie un kit, o lucrare executată sau un produs finit:
    // implicit „proiect executat” (portofoliu) — de confirmat editorial înainte de publicare.
    'default_delivery_stage' => 'executed_project',

    'page_templates' => [
        '' => 'home', 'contact' => 'form', 'configurator-cabane-lemn' => 'form',
        'politica-de-cookie' => 'legal', 'termeni-si-conditii' => 'legal', 'politica-de-confidentialitate' => 'legal',
    ],

    // Căi care NU devin entități (excepții explicite cu motiv).
    'exceptions' => [
        '#^/(cart|cos|checkout|finalizare|my-account|contul-meu|wishlist|shop|magazin)(/|$)#' => 'Pagină funcțională WooCommerce/wishlist — înlocuită de fluxul nou (magazin/checkout), nu se migrează ca text.',
        '#^/(feed|comments/feed)(/|$)|/feed/$#' => 'Flux RSS generat de WordPress — fără echivalent editorial.',
        '#^/author/#' => 'Arhivă de autor WordPress — fără echivalent; 410 sau redirect decis la lansare.',
        '#^/wp-(json|admin|login|includes)#' => 'Punct tehnic WordPress.',
        '#^/(cpt_layouts|layouts)/#' => 'Șablon de antet/subsol al builder-ului (ThemeREX layouts) — se reconstruiește în layout-ul nou.',
        '#^/(elementor_library|adp-popup)/#' => 'Șablon/popup al builder-ului — nu este pagină publică.',
        '#\?(s|add-to-cart|replytocom|wc-ajax)=#' => 'URL cu parametri funcționali (căutare/coș) — nu este pagină.',
    ],

    'crm' => [
        'system' => 'crm_v031',
        'timezone' => 'Europe/Bucharest',
        'documents_dir' => 'crm/legacy/documents', // pe discul privat `local`
        'role_map' => ['super_admin' => 'superadmin', 'admin' => 'admin', 'sales' => 'sales', 'viewer' => 'sales'],
        // Chei de setări care NU se importă în clar (se listează pentru rotație).
        'secret_setting_patterns' => ['token', 'secret', 'password', 'pass', 'api_key', 'apikey', 'smtp_user', 'private'],
        // Chei confidențiale comercial: se importă marcate is_secret (nu apar în interfețe publice).
        'confidential_setting_keys' => ['estimate_price_sqm'],
    ],
];
