<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class CrawlerTrafficLog
{
    private const MAX_SCAN_BYTES = 8 * 1024 * 1024;
    private const FINISHED = '~\A\[([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})\] \[INFO\] \[traffic\] Request finished(?: (.*))?\r?\z~';
    private const BOTS = ['OAI-SearchBot', 'Claude-SearchBot'];

    public function __construct(private string $directory)
    {
    }

    public function read(string $date, string $bot, int $limit): array
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || !in_array($bot, ['all', ...self::BOTS], true)
            || $limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Invalid crawler log query.');
        }

        $path = $this->directory . '/app-' . $date . '.log';
        if (is_link($this->directory) || is_link($path)) {
            throw new RuntimeException('Crawler log is a symbolic link.');
        }
        if (is_dir($this->directory) && !is_readable($this->directory)) {
            throw new RuntimeException('Crawler log directory is not readable.');
        }

        $available = file_exists($path);
        [$tail, $scanTruncated] = $available ? $this->readTail($path) : ['', false];
        $entries = [];
        $matches = 0;
        $malformed = 0;
        $bots = $bot === 'all' ? self::BOTS : [$bot];
        foreach (array_reverse(explode("\n", $tail)) as $line) {
            if (!preg_match(self::FINISHED, $line, $record)) {
                continue;
            }
            $request = json_decode($record[2] ?? '', true);
            if (!is_array($request)) {
                ++$malformed;
                continue;
            }
            if (($request['channel'] ?? null) !== 'public' || !in_array($request['method'] ?? null, ['GET', 'HEAD'], true)) {
                continue;
            }
            $agent = $request['user_agent'] ?? '';
            foreach ($bots as $name) {
                if (!preg_match('~(?<![a-z0-9_-])' . $name . '(?![a-z0-9_-])~i', (string) $agent)) {
                    continue;
                }
                ++$matches;
                if (count($entries) < $limit) {
                    $status = $request['status_code'] ?? null;
                    $ip = filter_var($request['ip'] ?? '', FILTER_VALIDATE_IP);
                    $entries[] = [
                        'time' => $record[1],
                        'bot' => $name,
                        'method' => $request['method'],
                        'source_ip' => $ip === false ? null : $ip,
                        'http_status' => is_int($status) && $status >= 100 && $status <= 599 ? $status : null,
                    ];
                }
                break;
            }
        }

        return [
            'log_available' => $available,
            'scanned_matches' => $matches,
            'malformed_records' => $malformed,
            'scan_truncated' => $scanTruncated,
            'truncated' => $matches > $limit,
            'entries' => $entries,
        ];
    }

    private function readTail(string $path): array
    {
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            throw new RuntimeException('Crawler log could not be opened.');
        }
        try {
            if (!flock($file, LOCK_SH) || ($stat = fstat($file)) === false) {
                throw new RuntimeException('Crawler log could not be read.');
            }
            $offset = max(0, $stat['size'] - self::MAX_SCAN_BYTES);
            $start = max(0, $offset - 1);
            $length = $stat['size'] - $start;
            if (fseek($file, $start) !== 0
                || ($tail = stream_get_contents($file, $length)) === false || strlen($tail) !== $length) {
                throw new RuntimeException('Crawler log could not be read.');
            }
            if ($offset > 0) {
                $boundary = strpos($tail, "\n");
                if ($boundary === false) {
                    throw new RuntimeException('Crawler log contains an oversized record.');
                }
                $tail = substr($tail, $boundary + 1);
            }

            return [$tail, $offset > 0];
        } finally {
            fclose($file);
        }
    }
}
