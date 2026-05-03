<?php

namespace PoliteCrawler\HttpClient;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use PoliteCrawler\RateLimiter\RedisRateLimiter;
use PoliteCrawler\Robots\RobotsTxtParser;

class PoliteGuzzleClient
{
    private Client $client;
    private RedisRateLimiter $rateLimiter;
    private array $domainRobotsCache = [];
    private UserAgentRotator $userAgentRotator;
    private string $userEmail;
    private int $maxRetries;
    private array $retryCounts = [];

    public function __construct(
        RedisRateLimiter $rateLimiter,
        UserAgentRotator $userAgentRotator,
        string $userEmail,
        int $maxRetries = 3
    ) {
        $this->rateLimiter = $rateLimiter;
        $this->userAgentRotator = $userAgentRotator;
        $this->userEmail = $userEmail;
        $this->maxRetries = $maxRetries;

        $handlerStack = HandlerStack::create();
        $handlerStack->push(Middleware::retry($this->retryDecider(), $this->retryDelay()));

        $this->client = new Client([
            'timeout' => 30,
            'handler' => $handlerStack,
            'allow_redirects' => ['max' => 5]
        ]);
    }

    public function get(string $url, string $domain, int $depth = 0): ?array
    {
        // Check robots.txt
        if (!$this->isAllowedByRobots($domain, $url)) {
            $this->log($domain, "Blocked by robots.txt: $url");
            return null;
        }

        // Rate limit
        $this->rateLimiter->waitIfNeeded($domain);

        // Rotate user agent
        $userAgent = $this->userAgentRotator->getRandom();
        $headers = [
            'User-Agent' => $userAgent . " (+{$this->userEmail})",
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'en-US,en;q=0.5',
            'Accept-Encoding' => 'gzip, deflate',
            'Connection' => 'keep-alive',
            'Upgrade-Insecure-Requests' => '1'
        ];

        try {
            $response = $this->client->get($url, ['headers' => $headers]);
            $statusCode = $response->getStatusCode();

            $result = [
                'url' => $url,
                'domain' => $domain,
                'status_code' => $statusCode,
                'content_length' => strlen($response->getBody()),
                'html' => (string)$response->getBody(),
                'depth' => $depth,
                'crawled_at' => date('Y-m-d H:i:s')
            ];

            $this->log($domain, "Crawled: $url (HTTP $statusCode)");
            return $result;

        } catch (\Exception $e) {
            $this->log($domain, "Error crawling $url: " . $e->getMessage(), 'error');
            return [
                'url' => $url,
                'domain' => $domain,
                'error_message' => $e->getMessage(),
                'crawled_at' => date('Y-m-d H:i:s'),
                'depth' => $depth
            ];
        }
    }

    private function isAllowedByRobots(string $domain, string $url): bool
    {
        if (!isset($this->domainRobotsCache[$domain])) {
            $parser = new RobotsTxtParser();
            $this->domainRobotsCache[$domain] = $parser->parse($domain);
        }

        return $this->domainRobotsCache[$domain]->isAllowed($url);
    }

    private function retryDecider(): callable
    {
        return function (
            $retries,
            RequestInterface $request,
            ?ResponseInterface $response = null,
            ?\Exception $exception = null
        ) {
            if ($retries >= $this->maxRetries) {
                return false;
            }

            // Retry on 429 (rate limit) or 503 (server error)
            if ($response && in_array($response->getStatusCode(), [429, 503])) {
                $domain = parse_url($request->getUri(), PHP_URL_HOST);
                $this->retryCounts[$domain] = ($this->retryCounts[$domain] ?? 0) + 1;
                $this->log($domain, "Retry {$retries}/{$this->maxRetries} for {$request->getUri()}");
                return true;
            }

            // Retry on connection/timeout exceptions
            if ($exception && in_array($exception->getCode(), [28, 7, 6])) {
                return true;
            }

            return false;
        };
    }

    private function retryDelay(): callable
    {
        return function ($retries) {
            // Exponential backoff: 2, 4, 8 seconds
            return pow(2, $retries - 1);
        };
    }

    private function log(string $domain, string $message, string $level = 'info'): void
    {
        echo "[$level] [$domain] $message" . PHP_EOL;
    }
}