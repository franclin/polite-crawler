<?php

namespace PoliteCrawler\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use PoliteCrawler\HttpClient\PoliteGuzzleClient;
use PoliteCrawler\HttpClient\UserAgentRotator;
use PoliteCrawler\RateLimiter\RedisRateLimiter;
use PoliteCrawler\Parser\HtmlParser;
use PoliteCrawler\Storage\MySqlStorage;
use Predis\Client as RedisClient;

class CrawlCommand extends Command
{
    protected static $defaultName = 'crawler:start';

    protected function configure(): void
    {
        $this
            ->setDescription('Start a polite web crawl')
            ->addArgument('url', InputArgument::REQUIRED, 'Starting URL')
            ->addOption('depth', 'd', InputOption::VALUE_OPTIONAL, 'Maximum crawl depth', 2)
            ->addOption('max-urls', 'm', InputOption::VALUE_OPTIONAL, 'Maximum URLs to crawl', 100)
            ->addOption('rate-limit', 'r', InputOption::VALUE_OPTIONAL, 'Requests per second', 1);
            // Note: --verbose is built into Symfony Console - do NOT define it manually
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $startUrl = $input->getArgument('url');
        $maxDepth = (int)$input->getOption('depth');
        $maxUrls = (int)$input->getOption('max-urls');
        $rateLimit = (float)$input->getOption('rate-limit');
        $verbose = $input->getOption('verbose'); // This works automatically

        // Load environment variables
        //$dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
        // Look for .env in multiple possible locations
        $possiblePaths = [
            __DIR__ . '/../..',  // When running from command
            '/app',              // When running in Docker
            getcwd()             // Current working directory
        ];

        $dotenvLoaded = false;
        foreach ($possiblePaths as $path) {
            if (file_exists($path . '/.env')) {
                $dotenv = \Dotenv\Dotenv::createImmutable($path);
                $dotenv->load();
                $dotenvLoaded = true;
                break;
            }
        }
        
        if (!$dotenvLoaded) {
            $io->error('Could not find .env file in expected locations.');
            return Command::FAILURE;
        }

        // Initialize components
        $redis = new RedisClient([
            'scheme' => 'tcp',
            'host' => $_ENV['REDIS_HOST'],
            'port' => $_ENV['REDIS_PORT']
        ]);

        $rateLimiter = new RedisRateLimiter($redis, (int)$rateLimit);
        $storage = new MySqlStorage(
            $_ENV['DB_HOST'],
            $_ENV['DB_NAME'],
            $_ENV['DB_USER'],
            $_ENV['DB_PASSWORD'],
            (int)($_ENV['DB_PORT'] ?? 3306)
        );

        $userAgentRotator = new UserAgentRotator();
        $httpClient = new PoliteGuzzleClient($rateLimiter, $userAgentRotator, 'franclin@netcourrier.com');
        $parser = new HtmlParser();

        $io->title('Polite Web Crawler');
        $io->text([
            "Starting URL: $startUrl",
            "Max depth: $maxDepth",
            "Max URLs: $maxUrls",
            "Rate limit: $rateLimit req/sec per domain",
        ]);

        $queue = [[$startUrl, 0]];
        $crawledUrls = [];
        $totalCrawled = 0;
        $totalErrors = 0;

        while (!empty($queue) && $totalCrawled < $maxUrls) {
            [$url, $depth] = array_shift($queue);
            $domain = parse_url($url, PHP_URL_HOST);

            if (in_array($url, $crawledUrls)) {
                if ($verbose) $io->comment("Skipping already crawled: $url");
                continue;
            }

            if ($storage->isUrlCrawled($url)) {
                if ($verbose) $io->comment("Skipping previously crawled: $url");
                $crawledUrls[] = $url;
                continue;
            }

            $io->writeln("[" . ($totalCrawled + 1) . "/$maxUrls] Crawling: $url (depth $depth)");

            $result = $httpClient->get($url, $domain, $depth);

            if ($result && isset($result['status_code'])) {
                // Parse HTML
                if ($result['status_code'] === 200 && isset($result['html'])) {
                    $result['title'] = $parser->extractTitle($result['html']);
                    $storage->saveCrawledUrl($result);

                    // Extract and queue new URLs
                    $newUrls = $parser->extractUrls($result['html'], $url);
                    foreach ($newUrls as $newUrl) {
                        $newDomain = parse_url($newUrl, PHP_URL_HOST);
                        if ($newDomain === $domain && $depth < $maxDepth) {
                            if (!in_array($newUrl, $crawledUrls) && !$storage->isUrlCrawled($newUrl)) {
                                $queue[] = [$newUrl, $depth + 1];
                                if ($verbose) $io->writeln("  → Queued: $newUrl");
                            }
                        }
                    }
                    $io->writeln("  → Title: " . ($result['title'] ?? 'No title'));
                    $io->writeln("  → Found " . count($newUrls) . " links");
                    $totalCrawled++;
                } else {
                    $totalErrors++;
                    $storage->saveCrawledUrl($result);
                    $io->writeln("  → HTTP {$result['status_code']} (error logged)");
                }
            } elseif ($result && isset($result['error_message'])) {
                $totalErrors++;
                $storage->saveCrawledUrl($result);
                $io->writeln("  → Error: " . $result['error_message']);
            }

            $crawledUrls[] = $url;

            if ($totalCrawled % 10 === 0 && $totalCrawled > 0) {
                $io->writeln("  → Progress: $totalCrawled/$maxUrls crawled, queue size: " . count($queue));
            }
        }

        $io->success([
            "Crawl completed!",
            "URLs crawled: $totalCrawled",
            "Errors: $totalErrors"
        ]);

        return Command::SUCCESS;
    }
}