<?php

namespace App\Domain\Ops\Installer;

use App\Domain\Ops\Support\PhpCli;

/**
 * Logica wizardului de instalare (public/install.php este doar un front subțire).
 *
 * Reguli:
 *  - nu pornește fără secretul creat privat de proprietar în storage/install.secret (minim 24 de caractere);
 *  - secret greșit ⇒ refuz + blocare progresivă (stare în storage/install.attempts.json);
 *  - pași idempotenți cu stare în storage/install.state.json ⇒ reluare după eroare fără a strica ce s-a făcut;
 *  - nu resetează niciodată o bază populată; nu există parolă implicită;
 *  - după succes scrie storage/installed.lock și șterge secretul; lock-ul stă în storage/ (neatins de actualizări).
 */
final class Installer
{
    public const STEPS = ['requirements', 'config', 'migrate', 'admin', 'finish'];

    public const SECRET_MIN_LENGTH = 24;

    private const COMMON_PASSWORDS = ['password', 'parola', '123456', 'qwerty', 'admin', 'podreg', 'welcome', 'letmein', 'abc123', 'iloveyou', '111111', 'vitim'];

    public function __construct(
        private readonly string $basePath,
        private readonly AppRunner $app,
        private readonly ?string $publicPath = null,
        private readonly ?DatabaseProbe $probe = null,
    ) {}

    // --- stare ---------------------------------------------------------------------------------------------------

    public function lockFile(): string
    {
        return $this->basePath.'/storage/installed.lock';
    }

    public function secretFile(): string
    {
        return $this->basePath.'/storage/install.secret';
    }

    private function stateFile(): string
    {
        return $this->basePath.'/storage/install.state.json';
    }

    private function attemptsFile(): string
    {
        return $this->basePath.'/storage/install.attempts.json';
    }

    public function isLocked(): bool
    {
        return is_file($this->lockFile());
    }

    public function hasSecret(): bool
    {
        return $this->readSecret() !== null;
    }

    private function readSecret(): ?string
    {
        $file = $this->secretFile();
        if (! is_file($file)) {
            return null;
        }
        $secret = trim((string) file_get_contents($file));

        return strlen($secret) >= self::SECRET_MIN_LENGTH ? $secret : null;
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        $state = is_file($this->stateFile()) ? json_decode((string) file_get_contents($this->stateFile()), true) : null;

        return is_array($state) ? $state : ['done' => [], 'errors' => []];
    }

    private function saveState(array $state): void
    {
        file_put_contents($this->stateFile(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod($this->stateFile(), 0600);
    }

    private function markDone(string $step, array $extra = []): void
    {
        $state = $this->state();
        $state['done'][$step] = gmdate('c');
        unset($state['errors'][$step]);
        $this->saveState(array_merge($state, $extra));
    }

    private function markFailed(string $step, string $error): void
    {
        $state = $this->state();
        unset($state['done'][$step]);
        $state['errors'][$step] = ['at' => gmdate('c'), 'message' => mb_substr($error, 0, 1000)];
        $this->saveState($state);
    }

    public function isDone(string $step): bool
    {
        return isset($this->state()['done'][$step]);
    }

    /** Primul pas nefinalizat. */
    public function currentStep(): string
    {
        foreach (self::STEPS as $step) {
            if (! $this->isDone($step)) {
                return $step;
            }
        }

        return 'finish';
    }

    // --- acces ---------------------------------------------------------------------------------------------------

    public function guard(): void
    {
        if ($this->isLocked()) {
            throw new InstallerException('Aplicația este deja instalată. Installerul este blocat definitiv.', 'locked');
        }
        if (! $this->hasSecret()) {
            throw new InstallerException('Installerul nu este inițializat. Creează din File Manager fișierul storage/install.secret cu un secret propriu de cel puțin '.self::SECRET_MIN_LENGTH.' de caractere.', 'no_secret');
        }
    }

    /** Secunde rămase din blocarea pentru încercări greșite (0 = liber). */
    public function lockedOutFor(): int
    {
        $a = $this->attempts();

        return max(0, (int) ($a['until'] ?? 0) - time());
    }

    public function authenticate(string $given): bool
    {
        $this->guard();
        if (($wait = $this->lockedOutFor()) > 0) {
            throw new InstallerException('Prea multe încercări greșite. Încearcă din nou peste '.(int) ceil($wait / 60).' minute.', 'rate_limited');
        }
        $ok = hash_equals((string) $this->readSecret(), trim($given));
        $a = $this->attempts();
        if ($ok) {
            @unlink($this->attemptsFile());

            return true;
        }
        $a['count'] = (int) ($a['count'] ?? 0) + 1;
        if ($a['count'] >= 5) {
            // 5 greșeli ⇒ 15 min; apoi se dublează la fiecare încercare greșită (max 24 h)
            $a['until'] = time() + min(86400, 900 * (2 ** ($a['count'] - 5)));
        }
        file_put_contents($this->attemptsFile(), json_encode($a), LOCK_EX);
        @chmod($this->attemptsFile(), 0600);
        if (($a['until'] ?? 0) > time()) {
            throw new InstallerException('Prea multe încercări greșite. Installerul este blocat temporar.', 'rate_limited');
        }

        return false;
    }

    private function attempts(): array
    {
        $a = is_file($this->attemptsFile()) ? json_decode((string) file_get_contents($this->attemptsFile()), true) : null;

        return is_array($a) ? $a : [];
    }

    // --- pași ----------------------------------------------------------------------------------------------------

    /** @return list<array{key: string, label: string, ok: bool, detail: string, critical: bool}> */
    public function checkRequirements(): array
    {
        $this->guard();
        $checks = (new Requirements($this->basePath))->check();
        Requirements::passes($checks) ? $this->markDone('requirements') : $this->markFailed('requirements', 'Cerințe neîndeplinite.');

        return $checks;
    }

    /**
     * Validează datele, verifică baza (fără a o modifica), scrie .env și generează APP_KEY (o singură dată).
     *
     * @param  array<string, mixed>  $in
     * @return array{db: array, app_url: string}
     */
    public function configure(array $in): array
    {
        $this->guard();
        $errors = [];
        $url = rtrim(trim((string) ($in['app_url'] ?? '')), '/');
        if (! preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?(/[^\s]*)?$#', $url)) {
            $errors['app_url'] = 'Adresa site-ului nu este validă (ex. https://podreg.ro).';
        } elseif (str_starts_with($url, 'http://') && ! preg_match('#^http://(localhost|127\.0\.0\.1|\[::1\])(:\d+)?#', $url)) {
            $errors['app_url'] = 'În producție adresa trebuie să fie https://.';
        }

        $connection = ($in['db_connection'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $db = ['connection' => $connection];
        if ($connection === 'sqlite') {
            $db['database'] = trim((string) ($in['db_database'] ?? '')) ?: $this->basePath.'/storage/app/private/podreg.sqlite';
            if (str_starts_with($db['database'], rtrim($this->publicPath ?? $this->basePath.'/public', '/').'/')) {
                $errors['db_database'] = 'Fișierul SQLite nu poate sta în directorul public.';
            }
        } else {
            $db += [
                'host' => trim((string) ($in['db_host'] ?? 'localhost')) ?: 'localhost',
                'port' => (int) ($in['db_port'] ?? 3306) ?: 3306,
                'database' => trim((string) ($in['db_database'] ?? '')),
                'username' => trim((string) ($in['db_username'] ?? '')),
                'password' => (string) ($in['db_password'] ?? ''),
            ];
            foreach (['database' => 'Numele bazei de date', 'username' => 'Utilizatorul bazei de date'] as $k => $label) {
                if ($db[$k] === '' || ! preg_match('/^[A-Za-z0-9_.$-]{1,64}$/', $db[$k])) {
                    $errors['db_'.$k] = $label.' lipsește sau conține caractere nepermise.';
                }
            }
        }

        $mailer = in_array($in['mail_mailer'] ?? 'smtp', ['smtp', 'sendmail', 'log'], true) ? (string) ($in['mail_mailer'] ?? 'smtp') : 'smtp';
        $from = trim((string) ($in['mail_from_address'] ?? ''));
        if ($from !== '' && ! filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors['mail_from_address'] = 'Adresa expeditorului nu este validă.';
        }
        if ($mailer === 'smtp' && trim((string) ($in['mail_host'] ?? '')) === '') {
            $errors['mail_host'] = 'Serverul SMTP este obligatoriu (sau alege „doar jurnal” și configurezi ulterior).';
        }
        if ($errors) {
            throw new InstallerException('Verifică datele introduse.', 'validation', $errors);
        }

        $probe = ($this->probe ?? new DatabaseProbe)->probe($db);
        if (! $probe['ok']) {
            $this->markFailed('config', $probe['message']);
            throw new InstallerException($probe['message'], $probe['state'] === 'foreign' ? 'db_foreign' : 'db_error', ['db_database' => $probe['message']]);
        }

        $https = str_starts_with($url, 'https://');
        $values = [
            'APP_NAME' => 'PODREG',
            'APP_ENV' => 'production',
            'APP_DEBUG' => false,
            'APP_URL' => $url,
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => $connection,
            'SESSION_SECURE_COOKIE' => $https,
            'MAIL_MAILER' => $mailer,
        ];
        if ($connection === 'sqlite') {
            $values['DB_DATABASE'] = $db['database'];
        } else {
            $values += ['DB_HOST' => $db['host'], 'DB_PORT' => $db['port'], 'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password']];
        }
        if ($mailer === 'smtp') {
            $port = (int) ($in['mail_port'] ?? 465) ?: 465;
            $values += [
                'MAIL_HOST' => trim((string) $in['mail_host']),
                'MAIL_PORT' => $port,
                'MAIL_USERNAME' => trim((string) ($in['mail_username'] ?? '')),
                'MAIL_PASSWORD' => (string) ($in['mail_password'] ?? ''),
                'MAIL_SCHEME' => $port === 465 ? 'smtps' : 'smtp',
            ];
        }
        if ($from !== '') {
            $values['MAIL_FROM_ADDRESS'] = $from;
        }
        if ($this->publicPath && realpath($this->publicPath) !== realpath($this->basePath.'/public')) {
            $values['PODREG_PUBLIC_PATH'] = (string) realpath($this->publicPath);
        }

        (new EnvWriter($this->basePath))->write($values);

        // o configurare nouă invalidează pașii care depind de ea
        $state = $this->state();
        unset($state['done']['migrate'], $state['errors']['config']);
        $state['done']['config'] = gmdate('c');
        $state['db_state'] = $probe['state'];
        $state['app_url'] = $url;
        $this->saveState($state);

        return ['db' => $probe, 'app_url' => $url];
    }

    /** Redeschide pasul de configurare (ex. parolă DB greșită descoperită la migrare). APP_KEY se păstrează. */
    public function configureAgain(): void
    {
        $this->guard();
        $state = $this->state();
        unset($state['done']['config'], $state['done']['migrate']);
        $this->saveState($state);
    }

    /** Rulează migrările lipsă (niciodată fresh/reset) și datele de bază. Reluabil. */
    public function migrate(): string
    {
        $this->guard();
        if (! $this->isDone('config')) {
            throw new InstallerException('Configurarea nu este încheiată.', 'order');
        }
        try {
            $out = $this->app->artisan('migrate', ['--force' => true]);
            @set_time_limit(300); // încărcarea conținutului prelucrează și imagini
            $out .= $this->app->artisan('db:seed', ['--force' => true]);
            $out .= $this->app->artisan('podreg:install-content');
        } catch (\Throwable $e) {
            $this->markFailed('migrate', $e->getMessage());
            throw new InstallerException('Migrarea a eșuat: '.$e->getMessage().' — după remedierea cauzei apasă din nou „Rulează migrările”; pașii deja făcuți se păstrează.', 'migrate_failed');
        }
        $this->markDone('migrate');

        return $out;
    }

    public function needsAdmin(): bool
    {
        return $this->app->countUsers() === 0;
    }

    /** @return array<string, string> erori (gol = parolă acceptată) */
    public static function passwordErrors(string $password, string $email = '', string $name = ''): array
    {
        $e = [];
        if (mb_strlen($password) < 12) {
            $e[] = 'minimum 12 caractere';
        }
        if (! preg_match('/\p{L}/u', $password) || ! preg_match('/\d/', $password)) {
            $e[] = 'cel puțin o literă și o cifră';
        }
        $lower = mb_strtolower($password);
        foreach ([...self::COMMON_PASSWORDS, mb_strtolower(strtok($email, '@') ?: '')] as $bad) {
            if ($bad !== '' && mb_strlen($bad) >= 4 && str_contains($lower, $bad)) {
                $e[] = 'nu poate conține cuvinte evidente (numele firmei, „parola”, adresa de e-mail)';
                break;
            }
        }
        if (count(array_unique(mb_str_split($password))) < 6) {
            $e[] = 'prea puține caractere diferite';
        }

        return $e;
    }

    public function createAdmin(string $name, string $email, string $password, string $passwordConfirmation): void
    {
        $this->guard();
        if (! $this->isDone('migrate')) {
            throw new InstallerException('Rulează întâi migrările.', 'order');
        }
        if (! $this->needsAdmin()) {
            // bază existentă cu utilizatori: nu creăm conturi noi din installer
            $this->markDone('admin', ['admin_skipped' => true]);

            return;
        }
        $errors = [];
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['admin_name'] = 'Numele este obligatoriu.';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = 'Adresa de e-mail nu este validă.';
        }
        if ($password !== $passwordConfirmation) {
            $errors['admin_password'] = 'Parolele nu coincid.';
        } elseif ($pw = self::passwordErrors($password, $email, $name)) {
            $errors['admin_password'] = 'Parola nu respectă politica: '.implode('; ', $pw).'.';
        }
        if ($errors) {
            throw new InstallerException('Verifică datele administratorului.', 'validation', $errors);
        }
        $this->app->createAdmin($name, $email, $password);
        $this->markDone('admin');
    }

    public function testSmtp(string $to): void
    {
        $this->guard();
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new InstallerException('Adresa de test nu este validă.', 'validation', ['smtp_to' => 'Adresă invalidă.']);
        }
        try {
            $this->app->sendTestMail($to);
        } catch (\Throwable $e) {
            throw new InstallerException('Trimiterea de test a eșuat: '.mb_substr($e->getMessage(), 0, 300), 'smtp_failed');
        }
    }

    /** Linia exactă de cron pentru cPanel + starea heartbeat-ului. @return array{line: string, php: string, detected: bool, last_run: int|null} */
    public function cron(): array
    {
        $php = PhpCli::detect();
        $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
        $bin = $php ?? "/opt/cpanel/ea-php{$v}/root/usr/bin/php";
        $last = null;
        try {
            $last = $this->isDone('migrate') ? $this->app->lastCronRun() : null;
        } catch (\Throwable) {
        }

        return [
            'line' => "* * * * * {$bin} {$this->basePath}/artisan schedule:run >> /dev/null 2>&1",
            'php' => $bin,
            'detected' => $php !== null,
            'last_run' => $last,
        ];
    }

    /** Încheie instalarea: lock persistent, secret șters. */
    public function finish(): void
    {
        $this->guard();
        foreach (['requirements', 'config', 'migrate', 'admin'] as $step) {
            if (! $this->isDone($step)) {
                throw new InstallerException('Instalarea nu poate fi încheiată: pasul „'.$step.'” nu este finalizat.', 'order');
            }
        }
        if ($this->app->countUsers() === 0) {
            throw new InstallerException('Nu există niciun administrator.', 'order');
        }
        $version = trim((string) @file_get_contents($this->basePath.'/VERSION'));
        $payload = json_encode(['installed_at' => gmdate('c'), 'version' => $version], JSON_PRETTY_PRINT);
        if (file_put_contents($this->lockFile(), $payload, LOCK_EX) === false) {
            throw new InstallerException('Nu pot scrie fișierul de blocare storage/installed.lock.', 'lock_failed');
        }
        @chmod($this->lockFile(), 0444);
        try {
            $this->app->audit('install.completed', ['version' => $version]);
            $this->app->artisan('optimize:clear');
        } catch (\Throwable) {
        }
        @unlink($this->secretFile());
        @unlink($this->stateFile());
        @unlink($this->attemptsFile());
    }
}
