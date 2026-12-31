<?php

namespace App\Domain\Ops\PackageVerifier;

/** Regulile de conținut ale pachetelor — aceleași la build (scripts/build-package.php) și la verificare (config/ops.php). */
final class PackageRules
{
    /** Căi pe care un pachet NU le poate conține niciodată (date, secrete, starea instalării, cheia de încredere). */
    public const PROTECTED_PATHS = [
        '.env', '.env.*', 'storage/*', 'build-keys/*', 'dist/*', 'node_modules/*', '_kit/*', '.git/*',
        'resources/keys/*', 'bootstrap/cache/*', 'public/storage/*', 'public/podreg-path.php', 'tests/*',
    ];

    public const PROTECTED_EXCEPTIONS = ['.env.example'];

    /** Tipuri de fișiere acceptate. Executabile, scripturi shell, arhive și binare necunoscute sunt respinse. */
    public const ALLOWED_EXTENSIONS = [
        // cod și configurare
        'php', 'json', 'lock', 'xml', 'yml', 'yaml', 'neon', 'ini', 'dist', 'stub', 'tpl', 'twig', 'example', 'htaccess',
        // documentație și licențe
        'md', 'txt', 'rst', 'license',
        // front-end
        'js', 'mjs', 'cjs', 'ts', 'css', 'scss', 'map', 'html', 'htm', 'svg', 'webmanifest',
        // media și fonturi
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'pdf',
        // date ale bibliotecilor (dompdf, phpspreadsheet, intl, mime, certificate CA)
        'afm', 'ufm', 'ser', 'dat', 'csv', 'xsd', 'xsl', 'dtd', 'rng', 'ent', 'mo', 'po', 'pot', 'pem', 'crt', 'icc', 'pub', 'sql', 'res', 'bin', 'gitignore', 'gitkeep',
        // fișiere-resursă citite de biblioteci (completări de consolă Symfony, imagine încorporată); nu sunt executate de server
        'bash', 'zsh', 'fish', 'base64',
    ];

    /** Fișiere fără extensie acceptate (numele exact). */
    public const ALLOWED_BASENAMES = ['artisan', 'VERSION', 'LICENSE', 'NOTICE', 'AUTHORS', 'CHANGELOG', 'COPYING', 'README', 'UPGRADE', 'SECURITY', 'COPYRIGHT', 'PATENTS', 'CREDITS', 'INSTALL', 'CONTRIBUTORS', 'BACKERS', 'config', 'functions'];

    /** @return array<string, mixed> opțiunile pentru PackageVerifier */
    public static function options(): array
    {
        return [
            'product' => 'podreg',
            'protected_paths' => self::PROTECTED_PATHS,
            'protected_exceptions' => self::PROTECTED_EXCEPTIONS,
            'allowed_extensions' => self::ALLOWED_EXTENSIONS,
            'allowed_basenames' => self::ALLOWED_BASENAMES,
        ];
    }
}
