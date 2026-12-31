<?php

namespace App\Domain\Google;

use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Citire (numai citire) din Google Search Console cu un cont de serviciu creat de proprietar.
 * Cheia stă criptată în setări și nu este afișată nicăieri; raportul se păstrează local și se reîmprospătează zilnic.
 */
class SearchConsole
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    private const DAYS = 28;

    public static function connected(): bool
    {
        return filled(setting('google.sc_credentials')) && filled(setting('google.sc_site'));
    }

    /** Adresa contului de serviciu: nu este secretă, proprietarul o adaugă ca utilizator în Search Console. */
    public static function serviceEmail(): ?string
    {
        return setting('google.sc_email');
    }

    /** „https://podreg.ro/” (proprietate cu prefix URL) sau „sc-domain:podreg.ro” (proprietate de domeniu). */
    public static function normalizeSite(?string $site): ?string
    {
        $site = trim((string) $site);
        if (preg_match('#^sc-domain:[a-z0-9.-]+\.[a-z]{2,}$#i', $site)) {
            return strtolower($site);
        }
        if (preg_match('#^https?://[a-z0-9.-]+\.[a-z]{2,}(/[^\s?\#]*)?$#i', $site)) {
            return rtrim($site, '/').'/';
        }

        return null;
    }

    /** @throws SearchConsoleException */
    public function connect(string $json): string
    {
        $key = json_decode(trim($json), true);
        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || ! filter_var($key['client_email'] ?? null, FILTER_VALIDATE_EMAIL)
            || ! is_string($key['private_key'] ?? null) || @openssl_pkey_get_private($key['private_key']) === false) {
            throw new SearchConsoleException('Fișierul nu este o cheie validă de cont de serviciu Google (JSON).');
        }
        Settings::set('google.sc_credentials', Crypt::encryptString(json_encode(['email' => $key['client_email'], 'key' => $key['private_key']])), 'google', true);
        Settings::set('google.sc_email', $key['client_email'], 'google');

        return $key['client_email'];
    }

    public function disconnect(): void
    {
        foreach (['google.sc_credentials', 'google.sc_email', 'google.sc_report', 'google.sc_error'] as $key) {
            Settings::set($key, null, 'google', $key === 'google.sc_credentials');
        }
    }

    /**
     * Aduce raportul și îl păstrează. O eroare nu șterge raportul bun de dinainte.
     *
     * @throws SearchConsoleException
     */
    public function refresh(): array
    {
        try {
            $report = $this->fetch();
        } catch (SearchConsoleException $e) {
            Settings::set('google.sc_error', ['message' => $e->getMessage(), 'at' => now()->toIso8601String()], 'google');
            throw $e;
        }
        Settings::set('google.sc_report', $report, 'google');
        Settings::set('google.sc_error', null, 'google');

        return $report;
    }

    private function fetch(): array
    {
        $site = self::normalizeSite(setting('google.sc_site'));
        if (! $site) {
            throw new SearchConsoleException('Completează întâi adresa proprietății din Search Console și salvează.');
        }
        $token = $this->token();
        // datele finale apar cu 2–3 zile întârziere, în fusul orar folosit de Google
        $end = Carbon::now('America/Los_Angeles')->subDays(3)->startOfDay();
        $start = $end->copy()->subDays(self::DAYS - 1);
        $prevEnd = $start->copy()->subDay();
        $prevStart = $prevEnd->copy()->subDays(self::DAYS - 1);
        $now = ['startDate' => $start->toDateString(), 'endDate' => $end->toDateString()];

        $report = [
            'site' => $site, 'from' => $now['startDate'], 'to' => $now['endDate'], 'fetched_at' => now()->toIso8601String(),
            'total' => $this->totals($this->query($site, $token, $now)),
            'previous' => $this->totals($this->query($site, $token, ['startDate' => $prevStart->toDateString(), 'endDate' => $prevEnd->toDateString()])),
            'queries' => $this->rows($this->query($site, $token, $now + ['dimensions' => ['query'], 'rowLimit' => 20])),
            'pages' => $this->rows($this->query($site, $token, $now + ['dimensions' => ['page'], 'rowLimit' => 20])),
            'ai' => null, 'ai_pages' => [],
        ];
        try {
            // apariții în răspunsurile AI din Google; nu toate proprietățile au aceste date, deci lipsa lor nu strică raportul
            $report['ai'] = $this->totals($this->query($site, $token, $now + ['scope' => 'generativeAi']));
            $report['ai_pages'] = $this->rows($this->query($site, $token, $now + ['scope' => 'generativeAi', 'dimensions' => ['page'], 'rowLimit' => 10]));
        } catch (SearchConsoleException) {
            $report['ai'] = null;
        }

        return $report;
    }

    private function query(string $site, string $token, array $body): array
    {
        $r = $this->send(fn () => Http::timeout(20)->withToken($token)->acceptJson()
            ->post('https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($site).'/searchAnalytics/query', $body));
        if ($r->successful()) {
            return (array) $r->json('rows', []);
        }
        throw new SearchConsoleException(match (true) {
            $r->status() === 403 && str_contains((string) $r->body(), 'accessNotConfigured'), str_contains((string) $r->body(), 'SERVICE_DISABLED') => 'În Google Cloud nu este pornit „Google Search Console API” pentru proiectul acestei chei.',
            in_array($r->status(), [403, 404], true) => 'Google nu dă acces la '.$site.'. Verifică adresa proprietății și adaugă contul '.self::serviceEmail().' ca utilizator în Search Console.',
            $r->status() === 429 => 'Prea multe cereri către Google. Încearcă din nou peste câteva minute.',
            default => 'Search Console a răspuns cu eroarea '.$r->status().'. Încearcă din nou mai târziu.',
        });
    }

    private function token(): string
    {
        try {
            $c = json_decode(Crypt::decryptString((string) setting('google.sc_credentials')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new SearchConsoleException('Cheia de acces lipsește sau nu mai poate fi citită. Conectează din nou contul de serviciu.');
        }
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
            'iss' => $c['email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => time(), 'exp' => time() + 3600,
        ], JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($unsigned, $signature, $c['key'], OPENSSL_ALGO_SHA256)) {
            throw new SearchConsoleException('Cheia de acces nu poate semna cererea. Conectează din nou contul de serviciu.');
        }
        $r = $this->send(fn () => Http::timeout(20)->asForm()->acceptJson()->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($signature),
        ]));
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            throw new SearchConsoleException('Google a refuzat cheia contului de serviciu. Verifică dacă nu a fost ștearsă și dacă ora serverului este corectă.');
        }

        return $r->json('access_token');
    }

    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new SearchConsoleException('Serverul nu poate ajunge la Google. Verifică la găzduire dacă sunt permise conexiunile de ieșire (HTTPS).');
        }
    }

    /** @return array{clicks:int,impressions:int,ctr:float,position:?float} */
    private function totals(array $rows): array
    {
        return $this->metrics($rows[0] ?? []);
    }

    /** @return list<array{key:string,clicks:int,impressions:int,ctr:float,position:?float}> */
    private function rows(array $rows): array
    {
        return array_map(fn ($r) => ['key' => mb_substr((string) ($r['keys'][0] ?? ''), 0, 300)] + $this->metrics($r), $rows);
    }

    private function metrics(array $r): array
    {
        return ['clicks' => (int) ($r['clicks'] ?? 0), 'impressions' => (int) ($r['impressions'] ?? 0), 'ctr' => round((float) ($r['ctr'] ?? 0), 4),
            'position' => isset($r['position']) ? round((float) $r['position'], 1) : null];
    }
}
