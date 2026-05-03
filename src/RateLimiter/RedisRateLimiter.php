<?php

namespace PoliteCrawler\RateLimiter;

use Predis\Client as RedisClient;

class RedisRateLimiter
{
    private RedisClient $redis;
    private int $defaultRateLimit;

    public function __construct(RedisClient $redis, int $defaultRateLimit = 1)
    {
        $this->redis = $redis;
        $this->defaultRateLimit = $defaultRateLimit;
    }

    public function waitIfNeeded(string $domain, ?int $rateLimit = null): void
    {
        $rateLimit = $rateLimit ?? $this->defaultRateLimit;
        $key = "ratelimit:{$domain}";
        $current = $this->redis->get($key);

        if ($current && $current >= $rateLimit) {
            // Sleep for 1 second
            echo "Rate limit reached for $domain, sleeping 1 second..." . PHP_EOL;
            sleep(1);
            $this->redis->del($key);
        }

        // Increment counter
        $this->redis->incr($key);
        $this->redis->expire($key, 1);
    }

    public function getQueueSize(string $queueName = 'crawl_queue'): int
    {
        return $this->redis->llen($queueName);
    }

    public function pushToQueue(string $url, int $depth, string $queueName = 'crawl_queue'): void
    {
        $this->redis->rpush($queueName, json_encode(['url' => $url, 'depth' => $depth]));
    }

    public function popFromQueue(string $queueName = 'crawl_queue'): ?array
    {
        $item = $this->redis->lpop($queueName);
        if ($item) {
            return json_decode($item, true);
        }
        return null;
    }
}