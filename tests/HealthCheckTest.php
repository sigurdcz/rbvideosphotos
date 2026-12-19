<?php

declare(strict_types=1);

use App\Services\HealthCheckFallbackStore;
use App\Services\HealthCheckHttpResponder;
use App\Services\HealthCheckService;
use App\Services\HealthOutageEstimator;
use App\Repositories\HealthCheckRepository;

function register_health_check_tests(callable $test, callable $assert): void
{
    $root = dirname(__DIR__);

    $test('outage bounds use neighboring checks and exclude monitoring gaps', function () use ($assert): void {
        $check = static fn(string $time, string $status): array => [
            'checked_at' => '2026-12-19 ' . $time . ':00', 'status' => $status,
        ];
        $checks = [
            $check('10:00', 'healthy'), $check('10:10', 'unhealthy'),
            $check('10:20', 'unhealthy'), $check('10:30', 'healthy'),
            $check('10:40', 'unhealthy'), $check('11:30', 'unhealthy'),
            $check('11:40', 'unhealthy'),
        ];
        $now = new DateTimeImmutable('2026-12-19T11:45:00Z');
        $outages = HealthOutageEstimator::estimate($checks, $now);
        $assert(count($outages) === 3);
        $assert($outages[0]['min_seconds'] === 600 && $outages[0]['max_seconds'] === 1800);
        $assert($outages[0]['state'] === 'recovered');
        $assert($outages[1]['state'] === 'unknown' && $outages[1]['max_seconds'] === null);
        $assert($outages[2]['state'] === 'ongoing' && $outages[2]['min_seconds'] === 600);
        $assert($outages[2]['previous_healthy'] === null && $outages[2]['max_seconds'] === null);
        $stale = HealthOutageEstimator::estimate($checks, $now->modify('+30 minutes'));
        $assert($stale[2]['state'] === 'unknown' && $stale[2]['min_seconds'] === 600);
    });

    $test('health log filters failures by site and UTC date and reports truncation', function () use ($assert): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE health_checks (
            id INTEGER PRIMARY KEY, site_id INTEGER, checked_at TEXT, status TEXT, http_status INTEGER,
            response_time_ms INTEGER, database_status TEXT, error_code TEXT, source TEXT
        )');
        $db->exec("INSERT INTO health_checks VALUES
            (1, 1, '2026-12-19 00:00:00', 'unhealthy', NULL, 15000, 'unknown', 'network_error', 'cron'),
            (2, 1, '2026-12-19 23:59:59', 'unhealthy', 503, 50, 'error', 'http_503', 'cron'),
            (3, 1, '2026-12-19 23:59:59', 'healthy', 200, 30, 'ok', NULL, 'cron'),
            (4, 1, '2026-12-20 00:00:00', 'unhealthy', 500, 35, 'unknown', 'http_500', 'cron'),
            (5, 2, '2026-12-19 23:59:59', 'unhealthy', 502, 60, 'unknown', 'http_502', 'cron')");
        $repo = new HealthCheckRepository($db);
        $date = new DateTimeImmutable('2026-12-19T00:00:00Z');
        $failures = $repo->recentChecks(1, 'unhealthy', $date, 1);
        $assert($failures['truncated'] && count($failures['entries']) === 1);
        $assert($failures['entries'][0]['checked_at'] === '2026-12-19T23:59:59Z');
        $assert($failures['entries'][0]['error_code'] === 'http_503' && $failures['entries'][0]['http_status'] === 503);
        $all = $repo->recentChecks(1, 'all', $date, 10);
        $assert(!$all['truncated'] && array_column($all['entries'], 'error_code') === [null, 'http_503', 'network_error']);
    });

    $test('health response parser accepts only a complete healthy contract', function () use ($assert): void {
        $now = new DateTimeImmutable('2026-10-21T10:00:00+02:00');
        $healthy = HealthCheckService::recordFromResponse([
            'status' => 200,
            'body' => '{"status":"ok","checks":{"application":"ok","database":"ok"}}',
            'duration_ms' => 123,
            'error' => null,
        ], $now);
        $assert($healthy['status'] === 'healthy' && $healthy['database_status'] === 'ok');
        $assert($healthy['checked_at'] === '2026-10-21 08:00:00');
        $assert($healthy['response_time_ms'] === 123 && $healthy['error_code'] === null);
        $assert(preg_match('~^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$~', $healthy['check_uuid']) === 1);

        $badStatus = HealthCheckService::recordFromResponse([
            'status' => 503, 'body' => '{"status":"error","checks":{"database":"error"}}',
            'duration_ms' => 10, 'error' => null,
        ], $now);
        $assert($badStatus['status'] === 'unhealthy' && $badStatus['error_code'] === 'http_503');
        $assert($badStatus['database_status'] === 'error');

        $badJson = HealthCheckService::recordFromResponse([
            'status' => 200, 'body' => '<html>proxy error</html>', 'duration_ms' => 9, 'error' => null,
        ], $now);
        $assert($badJson['status'] === 'unhealthy' && $badJson['error_code'] === 'invalid_json');

        $network = HealthCheckService::recordFromResponse([
            'status' => null, 'body' => '', 'duration_ms' => 15000, 'error' => 'network_error',
        ], $now);
        $assert($network['status'] === 'unhealthy' && $network['error_code'] === 'network_error');
    });

    $test('health target URL is explicit and limited to HTTP(S)', function () use ($assert): void {
        $assert(HealthCheckService::targetUrl(null, 'https://example.test/') === 'https://example.test/api/health');
        $assert(HealthCheckService::targetUrl('https://status.example.test/custom', 'https://ignored.test') === 'https://status.example.test/custom');
        foreach (['', 'ftp://example.test/api/health', 'not-a-url'] as $url) {
            $threw = false;
            try { HealthCheckService::targetUrl($url, null); } catch (InvalidArgumentException) { $threw = true; }
            $assert($threw, 'Invalid target must fail visibly: ' . $url);
        }
    });

    $test('health responder returns safe JSON and correct status without a session', function () use ($assert): void {
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            ob_start();
            $handled = (new HealthCheckHttpResponder(static fn(): bool => true))->serve('/api/health');
            $body = (string) ob_get_clean();
            $payload = json_decode($body, true);
            $assert($handled && http_response_code() === 200);
            $assert($payload === ['status' => 'ok', 'checked_at' => $payload['checked_at'], 'checks' => ['application' => 'ok', 'database' => 'ok']]);
            $assert(!str_contains($body, 'password') && !str_contains($body, 'host'));

            ob_start();
            (new HealthCheckHttpResponder(static fn(): bool => false))->serve('/api/health');
            $unhealthy = json_decode((string) ob_get_clean(), true);
            $assert(http_response_code() === 503 && $unhealthy['status'] === 'error' && $unhealthy['checks']['database'] === 'error');

            $assert((new HealthCheckHttpResponder(static fn(): bool => true))->serve('/other') === false);
        } finally {
            if ($previousMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $previousMethod;
            http_response_code(200);
        }
    });

    $test('health fallback replays records once and preserves malformed data', function () use ($assert): void {
        $dir = sys_get_temp_dir() . '/health-fallback-' . bin2hex(random_bytes(6));
        $path = $dir . '/pending.jsonl';
        $store = new HealthCheckFallbackStore($path);
        $records = [];
        $first = ['check_uuid' => '11111111-1111-4111-8111-111111111111', 'status' => 'unhealthy'];
        $second = ['check_uuid' => '22222222-2222-4222-8222-222222222222', 'status' => 'healthy'];
        try {
            $store->append($first);
            $store->append($second);
            $count = $store->replay(static function (array $record) use (&$records): void { $records[] = $record; });
            $assert($count === 2 && count($records) === 2);
            $assert($records[0]['source'] === 'recovered' && $records[1]['source'] === 'recovered');
            $assert((string) file_get_contents($path) === '' && $store->replay(static function (): void {}) === 0);

            file_put_contents($path, "not-json\n", LOCK_EX);
            $threw = false;
            try { $store->replay(static function (): void {}); } catch (RuntimeException) { $threw = true; }
            $assert($threw && (string) file_get_contents($path) === "not-json\n", 'Malformed fallback must remain visible and preserved.');
        } finally {
            if (is_file($path)) unlink($path);
            if (is_dir($dir)) rmdir($dir);
        }
    });

    $test('health endpoint, migration, cron and admin wiring stay connected', function () use ($assert, $root): void {
        $index = (string) file_get_contents($root . '/public/index.php');
        $health = strpos($index, 'HealthCheckHttpResponder())->serve');
        $visit = strpos($index, 'if (tryRecordVisitBeacon($earlyUri))');
        $auth = strpos($index, "Auth::start();\n");
        $assert($health !== false && $health < $visit && $visit < $auth, 'Health must run before visit analytics and session start.');
        $assert(!str_contains((string) file_get_contents($root . '/app/Services/SitemapGenerator.php'), '/api/health'));

        $migration = (string) file_get_contents($root . '/database/migrations/110_create_health_checks.sql');
        $assert(str_contains($migration, 'CREATE TABLE IF NOT EXISTS health_checks'));
        $assert(str_contains($migration, 'UNIQUE KEY health_checks_uuid'));
        $assert(str_contains((string) file_get_contents($root . '/database/schema.sql'), 'health_checks (migrace 110)'));

        $cron = (string) file_get_contents($root . '/bin/health-check.php');
        $assert(str_contains($cron, 'health-check-pending.jsonl') && str_contains($cron, 'exit($record[\'status\'] === \'healthy\' ? 0 : 1)'));
        $admin = (string) file_get_contents($root . '/admin/views/analytics/index.php');
        foreach (['Přehled', 'Health', 'Zdraví webu', 'Monitoring neběží', 'Denní zdraví', 'Návštěvnost (vlastní měření)', "\$activeView === 'overview'", "\$activeView === 'health'", "\$activeView === 'visits'"] as $text) {
            $assert(str_contains($admin, $text), 'Admin analytics missing: ' . $text);
        }
        $controller = (string) file_get_contents($root . '/app/Controllers/VisitAnalyticsController.php');
        $assert(str_contains($controller, "['overview', 'health', 'visits', 'events']"), 'Analytics view must use a fixed allowlist.');
        foreach (['health', 'visits', 'events'] as $detail) {
            $assert(str_contains($controller, "in_array(\$view, ['overview', '$detail'], true)"), 'Detail views must avoid unrelated analytics queries.');
        }
    });

    $test('analytics renders overview and both detailed sections independently', function () use ($assert, $root): void {
        $render = static function (string $view) use ($root): string {
            $days = 30;
            $activeView = $view;
            $visitEnabled = true;
            $eventEnabled = true;
            $hasSite = true;
            $loadError = null;
            $healthLoadError = null;
            $eventLoadError = null;
            $summary = [
                'from' => '2026-09-22', 'to' => '2026-10-21', 'visits' => 120, 'uniques' => 80,
                'consented_uniques' => 40, 'consent_share' => 33.3, 'bots' => 5,
                'daily' => [['day' => '2026-10-21', 'visits' => 10, 'uniques' => 8]],
                'top_paths' => [], 'top_referrers' => [], 'top_sources' => [], 'devices' => [],
            ];
            $healthSummary = [
                'uptime' => 99.5, 'checks' => 100, 'unhealthy' => 1, 'average_ms' => 85, 'stale' => false,
                'latest' => ['status' => 'healthy', 'checked_at' => '2026-10-21 10:00:00'],
                'daily' => [['day' => '2026-10-21', 'checks' => 10, 'unhealthy' => 0, 'uptime' => 100]],
                'recent_failures' => [],
                'outages' => [[
                    'first_failure' => 1000, 'last_failure' => 1600, 'recovered_at' => 2200,
                    'state' => 'recovered', 'min_seconds' => 600, 'max_seconds' => 1800,
                ]],
            ];
            $eventSummary = ['events' => 12];
            $_user = ['role' => 'admin', 'email' => 'admin@example.test'];
            $_csrfToken = 'test';
            $_SERVER['REQUEST_URI'] = '/admin/analytics?view=' . $view . '&days=30';
            ob_start();
            include $root . '/admin/views/analytics/index.php';
            return (string) ob_get_clean();
        };

        $overview = $render('overview');
        $assert(str_contains($overview, 'Souhrn zdraví webu a návštěvnosti'));
        $assert(str_contains($overview, 'Podrobný health') && str_contains($overview, 'Podrobná návštěvnost'));
        $assert(!str_contains($overview, 'Denní zdraví') && !str_contains($overview, 'Denní návštěvy'));
        $health = $render('health');
        $assert(str_contains($health, 'Denní zdraví') && !str_contains($health, 'Denní návštěvy'));
        $assert(str_contains($health, 'Odhad délky výpadků') && str_contains($health, '10 min až 30 min'));
        $assert(!str_contains($overview, 'Odhad délky výpadků'));
        $visits = $render('visits');
        $assert(str_contains($visits, 'Denní návštěvy') && !str_contains($visits, 'Denní zdraví'));
        $assert(str_contains($visits, 'view=overview&amp;days=30') && str_contains($visits, 'view=health&amp;days=30'));
    });
}
