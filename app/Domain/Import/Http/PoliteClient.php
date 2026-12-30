<?php

namespace App\Domain\Import\Http;

use App\Domain\Import\Support\UrlTool;
use Illuminate\Support\Facades\Http;

/**
 * Client HTTP „politicos”: exclusiv GET, un singur fir, pauză minimă între cereri,
 * User-Agent generic, respectă robots.txt, urmărește manual redirecturile (ca să le putem raporta).
 */
class PoliteClient
{
    private float $lastRequestAt = 0.0;

    /** @var array<string,RobotsTxt> */
    private array $robots = [];

    public int $requests = 0;

    public function get(string $url, bool $checkRobots = true): FetchResult
    {
        if ($checkRobots && ! $this->allowedByRobots($url)) {
            return new FetchResult($url, $url, 0, [], '', [], 'robots_disallow');
        }
        $chain = [];
        $current = $url;
        $max = (int) config('import.max_redirects', 5);
        for ($i = 0; $i <= $max; $i++) {
            try {
                $this->throttle();
                $response = $this->request()->get($current);
                $this->requests++;
            } catch (\Throwable $e) {
                return new FetchResult($url, $current, 0, [], '', $chain, mb_substr($e->getMessage(), 0, 300));
            }
            $status = $response->status();
            $location = $response->header('Location') ?: null;
            if ($status >= 300 && $status < 400 && $location) {
                $next = UrlTool::absolute($location, $current) ?? $location;
                $chain[] = ['url' => $current, 'status' => $status, 'location' => $next];
                $current = $next;

                continue;
            }
            $chain[] = ['url' => $current, 'status' => $status, 'location' => null];
            $headers = [];
            foreach ($response->headers() as $k => $v) {
                $headers[strtolower($k)] = is_array($v) ? implode(', ', $v) : (string) $v;
            }

            return new FetchResult($url, $current, $status, $headers, $response->body(), $chain);
        }

        return new FetchResult($url, $current, 0, [], '', $chain, 'too_many_redirects');
    }

    /**
     * Descarcă un fișier (GET) direct pe disc. Întoarce [status, content-type, eroare].
     *
     * @return array{status:int,type:string,error:?string}
     */
    public function download(string $url, string $dest): array
    {
        if (! $this->allowedByRobots($url)) {
            return ['status' => 0, 'type' => '', 'error' => 'robots_disallow'];
        }
        try {
            $this->throttle();
            $response = $this->request()->withOptions(['allow_redirects' => ['max' => 3], 'sink' => $dest])->timeout(300)->get($url);
            $this->requests++;
        } catch (\Throwable $e) {
            @unlink($dest);

            return ['status' => 0, 'type' => '', 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
        if (! is_file($dest) || filesize($dest) === 0) {
            file_put_contents($dest, $response->body()); // răspunsuri simulate în teste (fără sink)
        }
        if (! $response->successful()) {
            @unlink($dest);
        }

        return ['status' => $response->status(), 'type' => strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0])), 'error' => null];
    }

    public function allowedByRobots(string $url): bool
    {
        $p = parse_url($url) ?: [];
        if (empty($p['host'])) {
            return false;
        }
        $origin = ($p['scheme'] ?? 'https').'://'.$p['host'];
        if (! isset($this->robots[$origin])) {
            $this->robots[$origin] = new RobotsTxt('', '*'); // evită recursivitatea
            $res = $this->get($origin.'/robots.txt', false);
            $this->robots[$origin] = new RobotsTxt($res->ok() ? $res->body : '', (string) config('import.user_agent'));
        }

        return $this->robots[$origin]->allowed($url);
    }

    public function robotsFor(string $origin): RobotsTxt
    {
        $this->allowedByRobots(rtrim($origin, '/').'/');

        return $this->robots[rtrim($origin, '/')] ?? new RobotsTxt('');
    }

    private function request()
    {
        $options = ['allow_redirects' => false];
        if ($ca = config('import.ca_bundle')) {
            if (is_file($ca)) {
                $options['verify'] = $ca;
            }
        }

        return Http::withHeaders([
            'User-Agent' => (string) config('import.user_agent'),
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,application/json;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'ro,en;q=0.8',
        ])->withOptions($options)->timeout((int) config('import.timeout', 40))->connectTimeout(15);
    }

    private function throttle(): void
    {
        $delay = (int) config('import.delay_ms', 1100) / 1000;
        if ($delay > 0 && $this->lastRequestAt > 0) {
            $wait = $delay - (microtime(true) - $this->lastRequestAt);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }
        $this->lastRequestAt = microtime(true);
    }
}
