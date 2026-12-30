<?php

namespace App\Domain\Import\Http;

/** Parser minimal robots.txt (grupul potrivit agentului sau *), cu Allow/Disallow, * și $. */
final class RobotsTxt
{
    /** @var array<int,array{allow:bool,pattern:string}> */
    private array $rules = [];

    /** @var string[] */
    public array $sitemaps = [];

    public function __construct(string $body, string $userAgent = '*')
    {
        $groups = [];
        $current = [];
        $lastWasAgent = false;
        foreach (preg_split('/\R/', $body) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'sitemap') {
                $this->sitemaps[] = $v;
            } elseif ($k === 'user-agent') {
                if (! $lastWasAgent) {
                    $current = [];
                }
                $current[] = strtolower($v);
                $lastWasAgent = true;
                foreach ($current as $a) {
                    $groups[$a] ??= [];
                }
            } elseif (in_array($k, ['allow', 'disallow'], true)) {
                $lastWasAgent = false;
                foreach ($current as $a) {
                    if ($v !== '') {
                        $groups[$a][] = ['allow' => $k === 'allow', 'pattern' => $v];
                    }
                }
            } else {
                $lastWasAgent = false;
            }
        }
        $ua = strtolower($userAgent);
        $match = null;
        foreach (array_keys($groups) as $agent) {
            if ($agent !== '*' && str_contains($ua, $agent) && ($match === null || strlen($agent) > strlen($match))) {
                $match = $agent;
            }
        }
        $this->rules = $groups[$match ?? '*'] ?? [];
    }

    public function allowed(string $url): bool
    {
        $p = parse_url($url) ?: [];
        $target = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
        $best = null;
        foreach ($this->rules as $rule) {
            $regex = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule['pattern'], '#')).'#';
            if (preg_match($regex, $target)) {
                $len = strlen($rule['pattern']);
                if ($best === null || $len > $best['len'] || ($len === $best['len'] && $rule['allow'])) {
                    $best = ['len' => $len, 'allow' => $rule['allow']];
                }
            }
        }

        return $best === null ? true : $best['allow'];
    }
}
