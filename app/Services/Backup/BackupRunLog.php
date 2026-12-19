<?php

declare(strict_types=1);

namespace App\Services\Backup;

use RuntimeException;

final class BackupRunLog
{
    private const TAIL_BYTES = 65536;

    public function __construct(private string $directory)
    {
    }

    public function record(?array $result): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Adresář logů záloh nelze vytvořit.');
        }
        $now = time();
        $path = $this->path(gmdate('Y-m-d', $now));
        $entry = [
            'time' => gmdate(DATE_ATOM, $now),
            'status' => $result === null ? 'failed' : 'ok',
            'daily' => $result['daily'] ?? null,
            'weekly' => $result['weekly'] ?? null,
            'created_daily' => isset($result['created_daily']),
        ];
        $line = json_encode($entry, JSON_THROW_ON_ERROR) . "\n";
        if (@file_put_contents($path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException('Výsledek běhu se nepodařilo zapsat do logu záloh.');
        }
    }

    /** @return array{entries: array, truncated: bool} */
    public function read(string $date, int $limit): array
    {
        $path = $this->path($date);
        if (!file_exists($path)) {
            return ['entries' => [], 'truncated' => false];
        }
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            throw new RuntimeException('Log záloh nelze otevřít.');
        }
        try {
            if (!flock($file, LOCK_SH) || ($stat = fstat($file)) === false) {
                throw new RuntimeException('Log záloh nelze přečíst.');
            }
            // Include the byte before the window to detect a partial first record.
            $offset = max(0, $stat['size'] - self::TAIL_BYTES);
            if (fseek($file, max(0, $offset - 1)) !== 0
                || ($tail = stream_get_contents($file, self::TAIL_BYTES + 1)) === false) {
                throw new RuntimeException('Log záloh nelze přečíst.');
            }
            if ($offset > 0) {
                $boundary = strpos($tail, "\n");
                if ($boundary === false) {
                    throw new RuntimeException('Neplatný záznam v logu záloh.');
                }
                $tail = substr($tail, $boundary + 1);
            }
        } finally {
            fclose($file);
        }

        $lines = $tail === '' ? [] : explode("\n", rtrim($tail, "\n"));
        return [
            'entries' => array_map(
                static fn(string $line): array => json_decode($line, true, 16, JSON_THROW_ON_ERROR),
                array_reverse(array_slice($lines, -$limit))
            ),
            'truncated' => $offset > 0 || count($lines) > $limit,
        ];
    }

    private function path(string $date): string
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new \InvalidArgumentException('Použijte datum ve formátu YYYY-MM-DD.');
        }
        $path = $this->directory . '/backup-runs-' . $date . '.jsonl';
        if (is_link($this->directory) || is_link($path)) {
            throw new RuntimeException('Log záloh je symbolický odkaz.');
        }
        return $path;
    }
}
