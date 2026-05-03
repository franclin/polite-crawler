<?php

namespace PoliteCrawler\Storage;

use PDO;
use PDOException;

class MySqlStorage
{
    private PDO $pdo;

    public function __construct(string $host, string $dbname, string $user, string $password, int $port = 3306)
    {
        $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
        $this->pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    }

    public function saveCrawledUrl(array $data): bool
    {
        $sql = "INSERT INTO crawled_urls (url, domain, status_code, content_length, title, crawled_at, depth, error_message)
                VALUES (:url, :domain, :status_code, :content_length, :title, :crawled_at, :depth, :error_message)
                ON DUPLICATE KEY UPDATE
                status_code = VALUES(status_code),
                content_length = VALUES(content_length),
                title = VALUES(title),
                crawled_at = VALUES(crawled_at),
                depth = VALUES(depth),
                error_message = VALUES(error_message)";

        $stmt = $this->pdo->prepare($sql);
        
        return $stmt->execute([
            ':url' => $data['url'],
            ':domain' => $data['domain'],
            ':status_code' => $data['status_code'] ?? null,
            ':content_length' => $data['content_length'] ?? null,
            ':title' => $data['title'] ?? null,
            ':crawled_at' => $data['crawled_at'],
            ':depth' => $data['depth'] ?? 0,
            ':error_message' => $data['error_message'] ?? null
        ]);
    }

    public function isUrlCrawled(string $url): bool
    {
        $sql = "SELECT COUNT(*) FROM crawled_urls WHERE url = :url";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':url' => $url]);
        return $stmt->fetchColumn() > 0;
    }

    public function getCrawledUrls(int $limit = 100): array
    {
        $sql = "SELECT url, title, status_code, crawled_at FROM crawled_urls ORDER BY crawled_at DESC LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':limit' => $limit]);
        return $stmt->fetchAll();
    }

    public function logEvent(string $domain, string $url, string $eventType, string $message): void
    {
        $sql = "INSERT INTO crawl_logs (domain, url, event_type, message, created_at)
                VALUES (:domain, :url, :event_type, :message, NOW())";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':domain' => $domain,
            ':url' => $url,
            ':event_type' => $eventType,
            ':message' => $message
        ]);
    }
}