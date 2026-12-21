<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

final class AnonymousWebCountsRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function recordPageView(int $siteId, DateTimeImmutable $day, string $pagePath): void
    {
        $this->increment($siteId, $day, 'page_view', $pagePath);
    }

    public function recordRejectAll(int $siteId, DateTimeImmutable $day): void
    {
        $this->increment($siteId, $day, 'reject_all', '');
    }

    private function increment(int $siteId, DateTimeImmutable $day, string $metric, string $pagePath): void
    {
        $this->db->prepare(
            'INSERT INTO anonymous_web_counts (site_id, counted_on, metric, page_path, total)
             VALUES (?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE total = total + 1'
        )->execute([$siteId, $day->format('Y-m-d'), $metric, $pagePath]);
    }

    public function summary(int $siteId, int $days, DateTimeImmutable $today): array
    {
        $from = $today->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');
        $range = [$siteId, $from, $today->format('Y-m-d')];
        $where = ' WHERE site_id = ? AND counted_on BETWEEN ? AND ?';

        $daily = $this->db->prepare(
            "SELECT counted_on AS day,
                    SUM(CASE WHEN metric = 'page_view' THEN total ELSE 0 END) AS page_views,
                    SUM(CASE WHEN metric = 'reject_all' THEN total ELSE 0 END) AS reject_all
             FROM anonymous_web_counts" . $where . ' GROUP BY counted_on ORDER BY counted_on DESC'
        );
        $daily->execute($range);
        $byDay = $daily->fetchAll(PDO::FETCH_ASSOC);

        $pages = $this->db->prepare(
            "SELECT page_path AS label, SUM(total) AS visits FROM anonymous_web_counts"
            . $where . " AND metric = 'page_view' GROUP BY page_path ORDER BY visits DESC, page_path ASC LIMIT 10"
        );
        $pages->execute($range);

        return [
            'page_views' => array_sum(array_column($byDay, 'page_views')),
            'reject_all' => array_sum(array_column($byDay, 'reject_all')),
            'daily' => $byDay,
            'top_paths' => $pages->fetchAll(PDO::FETCH_ASSOC),
        ];
    }
}
