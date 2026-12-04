<?php

namespace App\Repositories;

use App\Core\Database;
use PDO;

class FaqRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function allBySite(int $siteId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM faq_items WHERE site_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$siteId]);
        return $stmt->fetchAll();
    }

    public function allActive(int $siteId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM faq_items WHERE site_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$siteId]);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM faq_items WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function create(array $d): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO faq_items (site_id, question, answer, sort_order, is_active) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $d['site_id'],
            $d['question']   ?? '',
            $d['answer']     ?? '',
            $d['sort_order'] ?? 0,
            $d['is_active']  ?? 1,
        ]);
        $id = (int)$this->db->lastInsertId();
        if (!empty($d['is_active'] ?? 1)) {
            $this->touchFaqPage((int)$d['site_id']);
        }
        return $id;
    }

    public function update(int $id, array $d): void
    {
        $previous = $this->findById($id);
        $stmt = $this->db->prepare(
            'UPDATE faq_items SET question=?, answer=?, sort_order=?, is_active=? WHERE id=?'
        );
        $stmt->execute([
            $d['question']   ?? '',
            $d['answer']     ?? '',
            $d['sort_order'] ?? 0,
            $d['is_active']  ?? 1,
            $id,
        ]);
        if ($previous && $stmt->rowCount() > 0 && (!empty($previous['is_active']) || !empty($d['is_active']))) {
            $this->touchFaqPage((int)$previous['site_id']);
        }
    }

    public function delete(int $id): void
    {
        $previous = $this->findById($id);
        $this->db->prepare('DELETE FROM faq_items WHERE id = ?')->execute([$id]);
        if ($previous && !empty($previous['is_active'])) {
            $this->touchFaqPage((int)$previous['site_id']);
        }
    }

    public function replaceAllBySite(int $siteId, array $items): void
    {
        $this->db->beginTransaction();

        try {
            $publicFields = static fn(array $item): array => [$item['question'], $item['answer']];
            $before = array_map($publicFields, $this->allActive($siteId));
            $this->db->prepare('DELETE FROM faq_items WHERE site_id = ?')->execute([$siteId]);

            $stmt = $this->db->prepare(
                'INSERT INTO faq_items (site_id, question, answer, sort_order, is_active) VALUES (?, ?, ?, ?, ?)'
            );

            foreach ($items as $item) {
                $question = trim((string)($item['question'] ?? ''));
                $answer   = trim((string)($item['answer'] ?? ''));

                if ($question === '' && $answer === '') {
                    continue;
                }

                $stmt->execute([
                    $siteId,
                    $question,
                    $answer,
                    (int)($item['sort_order'] ?? 0),
                    !empty($item['is_active']) ? 1 : 0,
                ]);
            }

            if ($before !== array_map($publicFields, $this->allActive($siteId))) {
                $this->touchFaqPage($siteId);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function touchFaqPage(int $siteId): void
    {
        $stmt = $this->db->prepare("UPDATE pages SET updated_at = CURRENT_TIMESTAMP
            WHERE site_id = ? AND url_path IN ('faq', '/faq', 'faq/', '/faq/')");
        $stmt->execute([$siteId]);
    }
}
