<?php

/*
 | Construiește pachetele cPanel ale PODREG (SE RULEAZĂ DOAR ÎN MEDIUL DE BUILD, niciodată în producție).
 |
 |   php scripts/build-package.php [opțiuni]
 |     --version=X.Y.Z            versiunea pachetului (implicit: fișierul VERSION)
 |     --compatible-from=a,b      versiuni din care se poate actualiza (ex. 0.1.0,0.1.*) — pentru pachetul de update
 |     --base-manifest=cale       manifestul pachetului complet anterior: dacă composer.lock e neschimbat, update-ul NU include vendor/
 |     --with-vendor              forțează includerea vendor/ în pachetul de update
 |     --type=both|full|update    (implicit both)
 |     --source=dir               sursa (implicit: rădăcina repo-ului)
 |     --overlay=dir              fișiere suplimentare copiate peste sursă (folosit de testul de update pentru „versiunea B”)
 |     --out=dir                  (implicit dist/)
 |     --work=dir                 director de lucru (implicit: temporar)
 |     --key=cale                 cheia privată Ed25519 (implicit build-keys/update-signing.key)
 |     --skip-assets              nu rula `vite build` (folosește public/build existent în sursă)
 |     --vendor-cache=dir         refolosește vendor/ de producție pentru același composer.lock (accelerează build-urile repetate)
 |     --node-modules=dir         node_modules folosit pentru vite build (implicit: <sursă>/node_modules)
 |     --keep-work                nu șterge directorul de lucru
 |
 | Conținut: aplicația + vendor de producție din composer.lock (--no-dev) + asseturi Vite compilate + asseturi Filament
 | + lang + ghiduri. Fără: .env, date, arhive istorice (_kit, *.zip, Prompt-*.md), chei private, dump-uri, node_modules, teste.
 | Reproductibil: ordine stabilă, timp fix (SOURCE_DATE_EPOCH), permisiuni și compresie fixe ⇒ aceleași hash-uri la rulări repetate.
 */

use App\Domain\Ops\PackageVerifier\PackageBuilder;
use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageRules;
use App\Domain\Ops\PackageVerifier\PackageVerifier;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$repo = dirname(__DIR__);
require $repo.'/vendor/autoload.php';

$opt = getopt('', ['version::', 'compatible-from::', 'base-manifest::', 'with-vendor', 'type::', 'source::', 'overlay::', 'out::', 'work::', 'key::', 'skip-assets', 'vendor-cache::', 'node-modules::', 'keep-work']);
$source = rtrim($opt['source'] ?? $repo, '/');
$out = rtrim($opt['out'] ?? $repo.'/dist', '/');
$type = $opt['type'] ?? 'both';
$keyFile = $opt['key'] ?? $repo.'/build-keys/update-signing.key';
$work = rtrim($opt['work'] ?? sys_get_temp_dir().'/podreg-build-'.bin2hex(random_bytes(4)), '/');
$stage = $work.'/stage';
$epoch = (int) (getenv('SOURCE_DATE_EPOCH') ?: 0);

$say = fn (string $m) => fwrite(STDERR, '['.date('H:i:s')."] {$m}\n");
$fail = function (string $m): never {
    fwrite(STDERR, "EROARE: {$m}\n");
    exit(1);
};
$run = function (string $cmd, string $cwd, array $env = []) use ($fail): string {
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env + getenv());
    $o = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) {
        $fail("Comanda a eșuat ({$code}): {$cmd}\n".substr($o, -3000));
    }

    return $o;
};

if (! is_file($keyFile)) {
    $fail("Lipsește cheia privată {$keyFile}. Rulează: php scripts/generate-signing-key.php");
}
$secretKey = base64_decode(trim(file_get_contents($keyFile)), true);
if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    $fail('Cheia privată este invalidă.');
}
$publicKey = sodium_crypto_sign_publickey_from_secretkey($secretKey);
$trusted = base64_decode(trim((string) @file_get_contents($source.'/resources/keys/update-signing.pub')), true);
if ($trusted !== $publicKey) {
    $fail('resources/keys/update-signing.pub nu corespunde cheii private: serverele ar respinge pachetul.');
}

// --- 1) lista fișierelor sursă --------------------------------------------------------------------------------------
$excludePrefixes = ['_kit/', 'tests/', 'node_modules/', 'dist/', 'build-keys/', '.git/', '.github/', '.claude/', 'storage/', 'bootstrap/cache/', 'scripts/', 'docs/', 'vendor/', 'public/build/', 'public/storage/', 'public/hot', 'database/database.sqlite'];
$excludeRegex = '~(^|/)(\.env(\..*)?|\.DS_Store|Thumbs\.db)$|\.(zip|sql|sqlite|sqlite3|log|gz|tgz|tar|key|pem|bak|orig|swp)$|^(Prompt-.*\.md|CLAUDE\.md|README\.md|phpunit\.xml|pint\.json|\.editorconfig|\.gitattributes|\.gitignore|URL-uri-.*\.csv|.*\.csv)$~';
$docs = ['docs/INSTALARE-CPANEL.md', 'docs/UPDATE-ROLLBACK.md', 'docs/RECUPERARE.md', 'docs/SECURITATE.md', 'docs/MANUAL-PATRON.md'];
$buildOnly = ['package.json', 'package-lock.json', 'vite.config.js', 'postcss.config.js', 'tailwind.config.js']; // necesare la build, nu în pachet
$buildOnlyPrefixes = ['resources/css/', 'resources/js/'];

$list = [];
if (is_dir($source.'/.git')) {
    $raw = $run('git ls-files -z --cached --others --exclude-standard', $source);
    $list = array_values(array_filter(explode("\0", $raw), fn ($p) => $p !== ''));
} else {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && ! $f->isLink()) {
            $list[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($source))), '/');
        }
    }
}
$keep = function (string $p) use ($excludePrefixes, $excludeRegex, $docs): bool {
    if (in_array($p, $docs, true) || $p === '.env.example') {
        return true;
    }
    foreach ($excludePrefixes as $prefix) {
        if (str_starts_with($p, $prefix)) {
            return false;
        }
    }

    if (str_starts_with($p, 'docs/screenshots/')) {
        return false; // capturi de lucru, nu fac parte din produs
    }
    if (preg_match('~^\.[^/]+$~', $p)) {
        return false; // fișiere ascunse din rădăcină (.npmrc, .nvmrc, .prettierrc …): unelte de dezvoltare
    }

    return ! preg_match($excludeRegex, $p);
};
$list = array_values(array_filter($list, fn ($p) => $keep($p) && is_file($source.'/'.$p) && ! is_link($source.'/'.$p)));
sort($list, SORT_STRING);
if (! in_array('artisan', $list, true) || ! in_array('composer.lock', $list, true)) {
    $fail('Sursa nu pare a fi aplicația (lipsesc artisan / composer.lock).');
}

// --- 2) staging ------------------------------------------------------------------------------------------------------
PackageVerifier::removeDir($stage);
@mkdir($stage, 0755, true);
$copy = function (string $from, string $to): void {
    @mkdir(dirname($to), 0755, true);
    if (! copy($from, $to)) {
        throw new RuntimeException("Nu pot copia {$from}");
    }
};
foreach ($list as $p) {
    $copy($source.'/'.$p, $stage.'/'.$p);
}
if (! empty($opt['overlay'])) {
    $overlay = rtrim($opt['overlay'], '/');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($overlay, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $copy($f->getPathname(), $stage.'/'.ltrim(substr($f->getPathname(), strlen($overlay)), '/'));
        }
    }
}
$version = $opt['version'] ?? trim((string) @file_get_contents($stage.'/VERSION'));
if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    $fail("Versiune invalidă: „{$version}”.");
}
file_put_contents($stage.'/VERSION', $version."\n");
if ($epoch <= 0) {
    // timp determinist: ultimul commit (dacă există), altfel 2027-01-01
    $epoch = is_dir($source.'/.git') ? (int) trim((string) @shell_exec('git -C '.escapeshellarg($source).' log -1 --format=%ct 2>/dev/null')) : 0;
    $epoch = $epoch > 0 ? $epoch : 1798761600;
}
$say("PODREG {$version} · SOURCE_DATE_EPOCH={$epoch} · ".count($list).' fișiere sursă');

// --- 3) vendor de producție din composer.lock -------------------------------------------------------------------------
$lockSha = hash_file('sha256', $stage.'/composer.lock');
$cache = isset($opt['vendor-cache']) ? rtrim($opt['vendor-cache'] ?: $work.'/../podreg-vendor-cache', '/').'/'.$lockSha : null;
$copyTree = function (string $from, string $to) use ($copy): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && ! $f->isLink()) {
            $copy($f->getPathname(), $to.'/'.ltrim(substr($f->getPathname(), strlen($from)), '/'));
        }
    }
};
if ($cache && is_file($cache.'/autoload.php')) {
    $say('vendor: din cache ('.substr($lockSha, 0, 12).')');
    $copyTree($cache, $stage.'/vendor');
} else {
    $say('vendor: composer install --no-dev (din composer.lock)…');
    $run('composer install --no-dev --no-scripts --no-interaction --no-progress --prefer-dist --optimize-autoloader 2>&1', $stage, ['COMPOSER_ALLOW_SUPERUSER' => '1']);
    if ($cache) {
        @mkdir($cache, 0755, true);
        $copyTree($stage.'/vendor', $cache);
    }
}

// --- 4) asseturi Filament publicate + Vite -----------------------------------------------------------------------------
$say('asseturi Filament (filament:assets)…');
@mkdir($stage.'/bootstrap/cache', 0755, true);
foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/app/public'] as $d) {
    @mkdir($stage.'/'.$d, 0755, true);
}
$buildEnv = ['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('b', 32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'APP_DEBUG' => 'false', 'OPS_ENFORCE_INSTALLED' => 'false'];
$run(escapeshellarg(PHP_BINARY).' artisan filament:assets --no-interaction 2>&1', $stage, $buildEnv);

if (isset($opt['skip-assets'])) {
    if (is_dir($source.'/public/build')) {
        $copyTree($source.'/public/build', $stage.'/public/build');
    }
} elseif (is_file($stage.'/package.json')) {
    $say('asseturi Vite (vite build)…');
    $nodeModules = rtrim($opt['node-modules'] ?? $source.'/node_modules', '/');
    if (! is_dir($nodeModules)) {
        $fail('Lipsește node_modules: rulează `npm ci` în mediul de build (sau dă --node-modules=…).');
    }
    symlink($nodeModules, $stage.'/node_modules');
    try {
        $run('node node_modules/vite/bin/vite.js build 2>&1', $stage, ['NODE_ENV' => 'production', 'APP_ENV' => 'production']);
    } finally {
        unlink($stage.'/node_modules');
    }
}
if (! is_file($stage.'/public/build/manifest.json')) {
    $say('ATENȚIE: public/build/manifest.json lipsește (fără asseturi Vite în pachet).');
}

// --- 5) curățenie + fișiere de pachet -----------------------------------------------------------------------------------
PackageVerifier::removeDir($stage.'/bootstrap/cache');
PackageVerifier::removeDir($stage.'/storage');
PackageVerifier::removeDir($stage.'/vendor/bin'); // linkuri simbolice; inutile în producție
foreach ($buildOnly as $p) {
    @unlink($stage.'/'.$p);
}
foreach ($buildOnlyPrefixes as $p) {
    PackageVerifier::removeDir($stage.'/'.rtrim($p, '/'));
}
// schelet gol pentru directoarele de lucru (doar în pachetul complet)
$skeleton = [];
foreach (['storage', 'storage/app', 'storage/app/private', 'storage/app/public', 'storage/framework', 'storage/framework/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $d) {
    @mkdir($stage.'/'.$d, 0755, true);
    file_put_contents($stage.'/'.$d.'/.gitignore', "*\n!.gitignore\n");
    $skeleton[] = $d.'/.gitignore';
}
// protecții web pentru cazul în care directorul aplicației ajunge sub rădăcina web
copy(__DIR__.'/package-files/root.htaccess', $stage.'/.htaccess');
copy(__DIR__.'/package-files/CITESTE-MA.txt', $stage.'/CITESTE-MA.txt');
foreach (['app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'resources', 'routes', 'vendor'] as $d) {
    if (is_dir($stage.'/'.$d)) {
        copy(__DIR__.'/package-files/deny.htaccess', $stage.'/'.$d.'/.htaccess');
    }
}

// --- 6) lista finală -------------------------------------------------------------------------------------------------------
$all = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($stage))), '/');
    if ($f->isLink()) {
        $say("omis (link simbolic): {$rel}");

        continue;
    }
    if ($f->isFile()) {
        $all[] = $rel;
    }
}
// în vendor rămân doar tipurile de fișiere acceptate de verificator (restul sunt unelte de dezvoltare ale bibliotecilor)
$rules = PackageRules::options();
$checker = new PackageVerifier($publicKey, $rules);
$dropped = [];
$final = [];
foreach ($all as $rel) {
    try {
        $checker->assertSafePath($rel);
        $checker->assertAllowed($rel, 'full');
        $final[] = $rel;
    } catch (PackageRejected $e) {
        if (str_starts_with($rel, 'vendor/')) {
            $dropped[] = $rel;

            continue;
        }
        $fail("Fișierul aplicației „{$rel}” nu poate intra în pachet: {$e->getMessage()}");
    }
}
sort($final, SORT_STRING);
if ($dropped) {
    $ext = array_count_values(array_map(fn ($p) => strtolower(pathinfo($p, PATHINFO_EXTENSION)) ?: basename($p), $dropped));
    arsort($ext);
    $say('vendor: '.count($dropped).' fișiere cu tip nepermis omise ('.implode(', ', array_map(fn ($k, $v) => "{$k}×{$v}", array_keys(array_slice($ext, 0, 12, true)), array_slice($ext, 0, 12, true))).')');
}
// verificare finală anti-scurgeri
foreach ($final as $rel) {
    if (preg_match('~(^|/)(\.env$|\.env\.(?!example$)|id_rsa|.*\.sqlite$|.*\.sql\.gz$)|^(_kit|tests|node_modules|build-keys|dist)/~', $rel) || ($rel !== 'resources/keys/update-signing.pub' && str_starts_with($rel, 'resources/keys/'))) {
        $fail("Fișier interzis în pachet: {$rel}");
    }
}
if (! is_file($stage.'/vendor/autoload.php')) {
    $fail('vendor/autoload.php lipsește din staging.');
}

$migrations = array_values(array_map(fn ($p) => basename($p, '.php'), array_filter($final, fn ($p) => str_starts_with($p, 'database/migrations/'))));
$meta = ['product' => 'podreg', 'version' => $version, 'php_min' => '8.3.0', 'composer_lock_sha256' => $lockSha, 'migrations' => $migrations];
@mkdir($out, 0755, true);
$results = [];

// --- 7) pachetul complet -----------------------------------------------------------------------------------------------------
if (in_array($type, ['both', 'full'], true)) {
    $zip = "{$out}/podreg-{$version}-full.zip";
    $r = PackageBuilder::build($stage, $final, $meta + ['type' => 'full', 'compatible_from' => [], 'vendor_included' => true], $secretKey, $zip, $epoch);
    file_put_contents("{$out}/podreg-{$version}-full.manifest.json", $r['manifest_json']);
    $checker->verify($zip); // autoverificare: exact ce va face serverul
    // probă de pornire: dezarhivăm pachetul și pornim consola aplicației DOAR din conținutul lui (prinde fișiere de bibliotecă omise)
    $probe = $work.'/probe';
    PackageVerifier::removeDir($probe);
    mkdir($probe, 0755, true);
    $za = new ZipArchive;
    $za->open($zip);
    $za->extractTo($probe);
    $za->close();
    $run(escapeshellarg(PHP_BINARY).' artisan list --raw --no-interaction 2>&1', $probe, ['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('x', 32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
    $run(escapeshellarg(PHP_BINARY).' artisan migrate --force --no-interaction 2>&1', $probe, ['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('x', 32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
    PackageVerifier::removeDir($probe);
    $say('probă de pornire din pachet: consola pornește, migrările rulează pe o bază goală');
    $results[basename($zip)] = $r;
    $say(sprintf('%s: %d fișiere, %.1f MB dezarhivat, %.1f MB arhivă', basename($zip), $r['files'], $r['bytes'] / 1048576, filesize($zip) / 1048576));
}

// --- 8) pachetul de actualizare ------------------------------------------------------------------------------------------------
if (in_array($type, ['both', 'update'], true)) {
    $from = array_values(array_filter(array_map('trim', explode(',', (string) ($opt['compatible-from'] ?? '')))));
    if ($from === []) {
        $say('pachet de update omis: lipsește --compatible-from=…');
    } else {
        $withVendor = isset($opt['with-vendor']);
        if (! $withVendor) {
            $baseLock = null;
            if (! empty($opt['base-manifest']) && is_file($opt['base-manifest'])) {
                $baseLock = json_decode((string) file_get_contents($opt['base-manifest']), true)['vendor']['composer_lock_sha256'] ?? null;
            }
            $withVendor = $baseLock !== $lockSha; // fără bază cunoscută sau lock schimbat ⇒ includem vendor
        }
        $paths = array_values(array_filter($final, function (string $p) use ($withVendor, $checker): bool {
            if (! $withVendor && str_starts_with($p, 'vendor/')) {
                return false;
            }
            try {
                $checker->assertAllowed($p, 'update'); // fără schelet storage/, fără cheia de încredere

                return true;
            } catch (PackageRejected) {
                return false;
            }
        }));
        $zip = "{$out}/podreg-{$version}-update.zip";
        $r = PackageBuilder::build($stage, $paths, $meta + ['type' => 'update', 'compatible_from' => $from, 'vendor_included' => $withVendor], $secretKey, $zip, $epoch);
        file_put_contents("{$out}/podreg-{$version}-update.manifest.json", $r['manifest_json']);
        $checker->verify($zip);
        $results[basename($zip)] = $r;
        $say(sprintf('%s: %d fișiere, vendor %s, din versiunile [%s], %.1f MB arhivă', basename($zip), $r['files'], $withVendor ? 'INCLUS' : 'neinclus (lock neschimbat)', implode(', ', $from), filesize($zip) / 1048576));
    }
}

// --- 9) SHA256SUMS (toate arhivele din dist/) -------------------------------------------------------------------------------------
$sums = '';
$zips = glob($out.'/*.zip') ?: [];
sort($zips, SORT_STRING);
foreach ($zips as $zip) {
    $sums .= hash_file('sha256', $zip).'  '.basename($zip)."\n";
}
file_put_contents($out.'/SHA256SUMS', $sums);
foreach ($results as $name => $r) {
    echo $r['zip_sha256'].'  '.$name."\n";
}
$say('amprenta cheii publice: '.hash('sha256', $publicKey));

if (! isset($opt['keep-work']) && ! isset($opt['work'])) {
    PackageVerifier::removeDir($work);
}
