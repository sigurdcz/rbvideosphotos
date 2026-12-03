<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use Throwable;

final class ContentTagRepository
{
    private const TABLES = [
        'articles' => 'blog_posts',
        'portfolio' => 'portfolio_entries',
        'media' => 'media',
    ];

    public static function normalize(mixed $tags): array
    {
        if (!is_array($tags) || !array_is_list($tags) || count($tags) > 30) {
            throw new InvalidArgumentException('Použijte seznam nejvýše 30 štítků.');
        }

        $unique = [];
        foreach ($tags as $tag) {
            if (!is_string($tag) || !mb_check_encoding($tag, 'UTF-8')) {
                throw new InvalidArgumentException('Každý štítek musí být platný text.');
            }
            $tag = trim(preg_replace('/\s+/u', ' ', $tag));
            if ($tag === '' || mb_strlen($tag, 'UTF-8') > 60 || preg_match('/\p{C}/u', $tag)) {
                throw new InvalidArgumentException('Štítek musí mít 1 až 60 znaků bez řídicích znaků.');
            }
            $unique[mb_strtolower($tag, 'UTF-8')] ??= $tag;
        }
        return array_values($unique);
    }

    public static function supports(string $type): bool
    {
        return isset(self::TABLES[$type]);
    }

    public function find(int $siteId, string $type, string|int $key): ?array
    {
        return $this->lookup(Database::getInstance(), $siteId, $type, $key);
    }

    public function replace(int $siteId, string $type, string|int $key, array $tags): ?array
    {
        $tags = self::normalize($tags);
        $encoded = json_encode($tags, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $item = $this->lookup($db, $siteId, $type, $key, true);
            if ($item !== null) {
                $table = self::TABLES[$type];
                $db->prepare("UPDATE {$table} SET tags = ? WHERE id = ?")->execute([$encoded, $item['id']]);
                $item['tags'] = $tags;
            }
            $db->commit();
            return $item;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function lookup(PDO $db, int $siteId, string $type, string|int $key, bool $lock = false): ?array
    {
        $table = self::TABLES[$type] ?? throw new InvalidArgumentException('Neznámý typ obsahu.');
        $column = is_int($key) ? 'id' : 'slug';
        $name = $type === 'media' ? 'original_filename' : 'title';
        $slug = $type === 'media' ? '' : ', slug';
        $sql = "SELECT id, {$name} AS title{$slug}, tags FROM {$table} WHERE site_id = ? AND {$column} = ?";
        $stmt = $db->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$siteId, $key]);
        $item = $stmt->fetch();
        if (!$item) {
            return null;
        }
        $item['id'] = (int)$item['id'];
        $item['tags'] = $item['tags'] === null ? [] : json_decode($item['tags'], true, 512, JSON_THROW_ON_ERROR);
        return $item;
    }
}
