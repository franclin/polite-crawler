<?php

namespace PoliteCrawler\Parser;

use Symfony\Component\DomCrawler\Crawler;

class HtmlParser
{
    public function extractUrls(string $html, string $baseUrl): array
    {
        $crawler = new Crawler($html);
        $urls = [];

        $crawler->filter('a')->each(function (Crawler $node) use (&$urls, $baseUrl) {
            $href = $node->attr('href');
            if ($href && !str_starts_with($href, '#') && !str_starts_with($href, 'mailto:')) {
                $absoluteUrl = $this->makeAbsoluteUrl($href, $baseUrl);
                if ($absoluteUrl && $this->shouldCrawl($absoluteUrl)) {
                    $urls[] = $absoluteUrl;
                }
            }
        });

        return array_unique($urls);
    }

    public function extractTitle(string $html): ?string
    {
        $crawler = new Crawler($html);
        $titleNode = $crawler->filter('title');
        if ($titleNode->count()) {
            return trim($titleNode->text());
        }
        return null;
    }

    private function makeAbsoluteUrl(string $href, string $baseUrl): ?string
    {
        if (filter_var($href, FILTER_VALIDATE_URL)) {
            return $href;
        }

        if (str_starts_with($href, '/')) {
            $parsed = parse_url($baseUrl);
            return $parsed['scheme'] . '://' . $parsed['host'] . $href;
        }

        if (str_starts_with($href, './')) {
            $href = substr($href, 2);
        }

        if (str_starts_with($baseUrl, '/')) {
            return $baseUrl . '/' . ltrim($href, '/');
        }

        return rtrim($baseUrl, '/') . '/' . ltrim($href, '/');
    }

    private function shouldCrawl(string $url): bool
    {
        $excludedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'zip', 'mp4', 'mp3'];
        $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
        
        if (in_array($extension, $excludedExtensions)) {
            return false;
        }

        $blockedPatterns = [
            '/wp-admin/i',
            '/login/i',
            '/signup/i',
            '/cart/i',
            '/checkout/i',
            '/logout/i'
        ];

        foreach ($blockedPatterns as $pattern) {
            if (preg_match($pattern, $url)) {
                return false;
            }
        }

        return true;
    }
}