<?php

namespace App\Domain\Ops\Installer;

/**
 * Front HTTP testabil al installerului: primește $_SERVER / $_POST / sesiunea și întoarce răspunsul (status, antete, HTML).
 * public/install.php doar pornește sesiunea nativă, cheamă handle() și trimite rezultatul.
 */
final class InstallerHttp
{
    public function __construct(private readonly Installer $installer, private readonly string $templateDir) {}

    /**
     * @param  array<string, mixed>  $server
     * @param  array<string, mixed>  $post
     * @param  array<string, mixed>  $session  (prin referință)
     * @return array{status: int, headers: array<string, string>, body: string, regenerate: bool}
     */
    public function handle(array $server, array $post, array &$session): array
    {
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        // blocat definitiv după instalare: nu dezvăluim nimic
        if ($this->installer->isLocked()) {
            return $this->respond(404, 'locked', []);
        }
        if (! self::isSecure($server)) {
            return $this->respond(403, 'insecure', []);
        }
        if (! $this->installer->hasSecret()) {
            return $this->respond(403, 'no-secret', ['min' => Installer::SECRET_MIN_LENGTH]);
        }

        $session['csrf'] ??= bin2hex(random_bytes(32));
        $view = ['csrf' => $session['csrf'], 'errors' => [], 'error' => null, 'notice' => null, 'old' => $session['old'] ?? [], 'output' => null];
        $regenerate = false;

        if ($method === 'POST') {
            if (! is_string($post['_token'] ?? null) || ! hash_equals((string) $session['csrf'], $post['_token'])) {
                return $this->respond(419, 'csrf', []);
            }
            $action = (string) ($post['action'] ?? '');

            try {
                if (empty($session['auth'])) {
                    if ($action !== 'login') {
                        return $this->respond(403, 'login', $view + ['wait' => $this->installer->lockedOutFor()]);
                    }
                    if ($this->installer->authenticate((string) ($post['secret'] ?? ''))) {
                        $session['auth'] = true;
                        $session['csrf'] = bin2hex(random_bytes(32));
                        $view['csrf'] = $session['csrf'];
                        $regenerate = true;
                    } else {
                        $view['error'] = 'Secretul nu este corect.';

                        return $this->respond(403, 'login', $view + ['wait' => 0]);
                    }
                } else {
                    $view = $this->act($action, $post, $session, $view);
                }
            } catch (InstallerException $e) {
                $view['error'] = $e->getMessage();
                $view['errors'] = $e->errors;
                if ($e->reason === 'rate_limited') {
                    return $this->respond(429, 'login', $view + ['wait' => $this->installer->lockedOutFor()]);
                }
                if ($e->reason === 'locked') {
                    return $this->respond(404, 'locked', []);
                }
            }
        }

        if ($this->installer->isLocked()) { // tocmai s-a încheiat
            unset($session['auth'], $session['old']);

            return $this->respond(200, 'done', ['app_url' => $view['app_url'] ?? '']);
        }
        if (empty($session['auth'])) {
            return $this->respond(200, 'login', $view + ['wait' => $this->installer->lockedOutFor()]);
        }

        $view['old'] = $session['old'] ?? [];
        $view['step'] = $this->installer->currentStep();
        $view['state'] = $this->installer->state();
        $view['checks'] = $view['checks'] ?? ($view['step'] === 'requirements' ? $this->installer->checkRequirements() : null);
        if ($view['step'] === 'requirements' && $view['checks'] && Requirements::passes($view['checks'])) {
            $view['step'] = $this->installer->currentStep();
        }
        $view['cron'] = in_array($view['step'], ['admin', 'finish'], true) ? $this->installer->cron() : null;
        $view['needs_admin'] = $view['step'] === 'admin' ? $this->installer->needsAdmin() : null;
        $view['default_url'] = self::guessUrl($server);

        return $this->respond($view['error'] ? 422 : 200, 'wizard', $view, $regenerate);
    }

    private function act(string $action, array $post, array &$session, array $view): array
    {
        switch ($action) {
            case 'requirements':
                $view['checks'] = $this->installer->checkRequirements();
                break;
            case 'configure':
                $keep = array_intersect_key($post, array_flip(['app_url', 'db_connection', 'db_host', 'db_port', 'db_database', 'db_username', 'mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_from_address']));
                $session['old'] = array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 255) : '', $keep); // fără parole
                $result = $this->installer->configure($post);
                $view['notice'] = 'Configurare salvată. '.$result['db']['message'];
                break;
            case 'reconfigure':
                // permite revenirea la configurare (ex. parolă DB greșită) fără a pierde restul
                $this->installer->configureAgain();
                break;
            case 'migrate':
                $view['output'] = $this->installer->migrate();
                $view['notice'] = 'Migrările au rulat cu succes.';
                break;
            case 'admin':
                $session['old']['admin_name'] = mb_substr((string) ($post['admin_name'] ?? ''), 0, 120);
                $session['old']['admin_email'] = mb_substr((string) ($post['admin_email'] ?? ''), 0, 190);
                $this->installer->createAdmin((string) ($post['admin_name'] ?? ''), (string) ($post['admin_email'] ?? ''), (string) ($post['admin_password'] ?? ''), (string) ($post['admin_password_confirmation'] ?? ''));
                $view['notice'] = 'Administratorul a fost creat.';
                break;
            case 'smtp_test':
                $this->installer->testSmtp((string) ($post['smtp_to'] ?? ''));
                $view['notice'] = 'Mesajul de test a fost trimis către '.htmlspecialchars((string) $post['smtp_to']).'. Verifică și folderul Spam.';
                break;
            case 'finish':
                $view['app_url'] = $this->installer->state()['app_url'] ?? '';
                $this->installer->finish();
                break;
            default:
                $view['error'] = 'Acțiune necunoscută.';
        }

        return $view;
    }

    /** HTTPS obligatoriu, cu excepția accesului strict local (dezvoltare / demonstrație). */
    public static function isSecure(array $server): bool
    {
        $https = (! empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off') || (int) ($server['SERVER_PORT'] ?? 0) === 443;
        if ($https) {
            return true;
        }
        $remote = (string) ($server['REMOTE_ADDR'] ?? '');
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($server['HTTP_HOST'] ?? '')));
        $local = in_array($remote, ['127.0.0.1', '::1'], true) && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        // în spatele unui proxy local care termină TLS (configurații cPanel cu nginx)
        $forwarded = strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' && in_array($remote, ['127.0.0.1', '::1'], true);

        return $local || $forwarded;
    }

    public static function guessUrl(array $server): string
    {
        $host = (string) ($server['HTTP_HOST'] ?? 'localhost');
        if (! preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
            $host = 'localhost';
        }
        $https = (! empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off') || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

        return ($https ? 'https' : 'http').'://'.$host;
    }

    private function respond(int $status, string $page, array $view, bool $regenerate = false): array
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        try {
            (function () use ($page, $view, $e): void {
                extract($view, EXTR_SKIP);
                require $this->templateDir.'/wizard.php';
            })();
            $body = (string) ob_get_clean();
        } catch (\Throwable $t) {
            ob_end_clean();
            throw $t;
        }

        return [
            'status' => $status,
            'headers' => [
                'Content-Type' => 'text/html; charset=utf-8',
                'Cache-Control' => 'no-store, private',
                'X-Robots-Tag' => 'noindex, nofollow',
                'X-Frame-Options' => 'DENY',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
            ],
            'body' => $body,
            'regenerate' => $regenerate,
        ];
    }
}
