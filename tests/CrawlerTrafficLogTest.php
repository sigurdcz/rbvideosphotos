<?php

declare(strict_types=1);

use App\Services\CrawlerTrafficLog;

function register_crawler_traffic_log_tests(callable $test, callable $assert): void
{
    $test('Crawler log reads existing CMS records and returns only allowed fields', function () use ($assert): void {
        $directory = sys_get_temp_dir() . '/cms-crawler-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $file = $directory . '/app-2026-12-19.log';
        $line = static function (string $agent, int $status, string $channel = 'public', string $event = 'finished'): string {
            return "[2026-12-19 08:15:00] [INFO] [traffic] Request $event "
                . json_encode([
                    'user_agent' => $agent,
                    'method' => 'GET',
                    'channel' => $channel,
                    'status_code' => $status,
                    'ip' => '192.0.2.1',
                    'uri' => '/private?token=redacted',
                    'referer' => 'https://example.test',
                    'user_email' => 'internal@example.test',
                ], JSON_THROW_ON_ERROR) . "\r\n";
        };
        try {
            file_put_contents($file,
                $line('OAI-SearchBot/1.4', 200)
                . $line('Fake-Claude-SearchBot/1.0', 403)
                . $line('Claude-SearchBot/1.0', 401, 'admin')
                . $line('Claude-SearchBot/1.0', 200, 'public', 'started')
                . $line('Claude-SearchBot/1.0', 429)
                . "[2026-12-19 08:15:00] [INFO] [traffic] Request finished\n"
            );
            $log = new CrawlerTrafficLog($directory);
            $result = $log->read('2026-12-19', 'all', 1);
            $assert($result['log_available'] && $result['truncated'] && !$result['scan_truncated']);
            $assert($result['scanned_matches'] === 2 && $result['malformed_records'] === 1);
            $assert($result['entries'] === [[
                'time' => '2026-12-19 08:15:00',
                'bot' => 'Claude-SearchBot',
                'method' => 'GET',
                'source_ip' => '192.0.2.1',
                'http_status' => 429,
            ]]);
            $assert($log->read('2026-12-19', 'OAI-SearchBot', 100)['entries'][0]['http_status'] === 200);
            $assert(!$log->read('2026-12-18', 'all', 50)['log_available']);

            try {
                $log->read('../2026-12-19', 'all', 50);
                $assert(false, 'Invalid date should be rejected.');
            } catch (\InvalidArgumentException $expected) {
            }
        } finally {
            unlink($file);
            rmdir($directory);
        }
    });
}
