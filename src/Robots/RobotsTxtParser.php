<?php

namespace PoliteCrawler\Robots;

use GuzzleHttp\Client;

class RobotsTxtParser
{
    private Client $client;
    private array $cache = [];

    public function __construct()
    {
        $this->client = new Client(['timeout' => 10]);
    }

    public function parse(string $domain): RobotsTxt
    {
        if (isset($this->cache[$domain])) {
            return $this->cache[$domain];
        }

        $robotsUrl = "https://{$domain}/robots.txt";
        $rules = ['allow' => [], 'disallow' => []];
        $userAgent = '*';
        $inCurrentSection = false;

        try {
            $response = $this->client->get($robotsUrl);
            $content = (string)$response->getBody();
            $lines = explode("\n", $content);

            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line) || str_starts_with($line, '#')) {
                    continue;
                }

                if (str_starts_with(strtolower($line), 'user-agent:')) {
                    $agent = trim(substr($line, 11));
                    $inCurrentSection = ($agent === '*' || $agent === $userAgent);
                    continue;
                }

                if ($inCurrentSection) {
                    if (str_starts_with(strtolower($line), 'allow:')) {
                        $rules['allow'][] = trim(substr($line, 6));
                    } elseif (str_starts_with(strtolower($line), 'disallow:')) {
                        $rules['disallow'][] = trim(substr($line, 9));
                    }
                }
            }
        } catch (\Exception $e) {
            // No robots.txt or unavailable - assume all allowed
            $rules = ['allow' => ['/'], 'disallow' => []];
        }

        $this->cache[$domain] = new RobotsTxt($rules['allow'], $rules['disallow']);
        return $this->cache[$domain];
    }
}

class RobotsTxt
{
    private array $allowPatterns;
    private array $disallowPatterns;

    public function __construct(array $allowPatterns, array $disallowPatterns)
    {
        $this->allowPatterns = $allowPatterns;
        $this->disallowPatterns = $disallowPatterns;
    }

    public function isAllowed(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';

        // Disallow takes precedence over allow
        foreach ($this->disallowPatterns as $pattern) {
            if ($this->matchesPattern($path, $pattern)) {
                return false;
            }
        }

        foreach ($this->allowPatterns as $pattern) {
            if ($this->matchesPattern($path, $pattern)) {
                return true;
            }
        }

        // Default: allow everything if no disallow rules
        return empty($this->disallowPatterns);
    }

    private function matchesPattern(string $path, string $pattern): bool
    {
        $pattern = preg_quote($pattern, '/');
        $pattern = str_replace('\*', '.*', $pattern);
        return preg_match("/^{$pattern}/", $path) === 1;
    }
}