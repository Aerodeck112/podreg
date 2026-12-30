<?php

/*
 | PODREG — installer temporar (front subțire; logica este în app/Domain/Ops/Installer).
 | Pornește doar dacă proprietarul a creat privat storage/install.secret; după instalare rămâne blocat
 | definitiv prin storage/installed.lock (fișier pe care pachetele de actualizare nu îl pot atinge).
 */

// Varianta „public_html”: aplicația stă în afara rădăcinii web, iar calea ei este în podreg-path.php.
$podregBase = is_file(__DIR__.'/podreg-path.php') ? rtrim((string) require __DIR__.'/podreg-path.php', '/') : dirname(__DIR__);

// Blocare persistentă — verificată la FIECARE cerere, înainte de a încărca orice altceva.
if (is_file($podregBase.'/storage/installed.lock') || ! is_file($podregBase.'/vendor/autoload.php')) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    exit("404 Not Found\n");
}

require $podregBase.'/vendor/autoload.php';

use App\Domain\Ops\Installer\Installer;
use App\Domain\Ops\Installer\InstallerHttp;
use App\Domain\Ops\Installer\LaravelAppRunner;

$secure = InstallerHttp::isSecure($_SERVER) && (! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');
session_name('podreg_install');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if (is_dir($podregBase.'/storage/framework/sessions') && is_writable($podregBase.'/storage/framework/sessions')) {
    session_save_path($podregBase.'/storage/framework/sessions');
}
session_start();
@set_time_limit(300);

try {
    $installer = new Installer($podregBase, new LaravelAppRunner($podregBase, null, __DIR__), __DIR__);
    $http = new InstallerHttp($installer, $podregBase.'/resources/views/ops/install');
    $response = $http->handle($_SERVER, $_POST, $_SESSION);
} catch (Throwable $e) {
    error_log('PODREG installer: '.$e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit("Eroare internă a installerului. Detaliile sunt în jurnalul de erori al serverului (cPanel → Errors).\n");
}

if ($response['regenerate']) {
    session_regenerate_id(true);
}
http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header($name.': '.$value);
}
echo $response['body'];
