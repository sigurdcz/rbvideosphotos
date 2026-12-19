<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Services\Backup\BackupArchive;
use App\Services\Backup\BackupRunLog;
use App\Services\Backup\LiveRestore;
use App\Services\Backup\RestoreLock;

$port = getenv('BACKUP_TEST_DB_PORT') ?: '3306';
$user = getenv('BACKUP_TEST_DB_USER');
$password = getenv('BACKUP_TEST_DB_PASS');
if ($user === false || $password === false) {
    fwrite(STDERR, "Set BACKUP_TEST_DB_USER and BACKUP_TEST_DB_PASS for a local test DB administrator.\n");
    exit(2);
}
$connect = static fn(string $schema = '') => new PDO(
    "mysql:host=127.0.0.1;port=$port;dbname=$schema;charset=utf8mb4",
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => false]
);
$assert = static function (bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException($reason);
    }
};
$reject = static function (callable $run, string $expected) use ($assert): void {
    try {
        $run();
    } catch (RuntimeException $error) {
        $assert(str_contains($error->getMessage(), $expected), 'Unexpected rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Invalid backup was accepted.');
};

$suffix = bin2hex(random_bytes(6));
$source = 'backup_source_' . $suffix;
$target = 'backup_target_' . $suffix;
$base = sys_get_temp_dir() . '/cms-backup-' . $suffix;
$admin = $connect();
$created = [];
try {
    foreach ([$source, $target] as $schema) {
        $admin->exec("CREATE DATABASE `$schema`");
        $created[] = $schema;
    }
    mkdir($base . '/storage/media/2026', 0700, true);
    mkdir($base . '/storage/templates', 0700, true);
    file_put_contents($base . '/storage/media/2026/photo.bin', "\x00\xFF\xA2");
    file_put_contents($base . '/storage/templates/theme.txt', 'Vlastní šablona');
    file_put_contents($base . '/storage/active-theme-key.txt', 'test-theme');
    file_put_contents($base . '/storage/do-not-export.txt', 'Secret');
    $db = $connect($source);
    $db->exec('CREATE TABLE parent (id BIGINT UNSIGNED PRIMARY KEY, title VARCHAR(100), payload BLOB) ENGINE=InnoDB');
    $db->exec('CREATE TABLE child (id INT AUTO_INCREMENT PRIMARY KEY, parent_id BIGINT UNSIGNED NOT NULL, FOREIGN KEY (parent_id) REFERENCES parent(id)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE sites (id INT PRIMARY KEY, domain VARCHAR(255) NOT NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE users (id INT PRIMARY KEY, password_hash VARCHAR(255) NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO sites VALUES (1, 'https://site.test')");
    $db->exec("INSERT INTO users VALUES (1, 'original')");
    $db->exec("INSERT INTO parent VALUES (18446744073709551615, 'Jívová', UNHEX('00FFA2')), (2, NULL, NULL)");
    $db->exec('INSERT INTO child VALUES (7, 18446744073709551615)');

    $archive = new BackupArchive($base . '/storage', $base . '/archives');
    $name = $archive->createDaily($db);
    $assert(is_string($name) && $archive->createDaily($db) === null, 'Expected one automatic archive in the UTC day.');
    $path = $archive->path($name);
    $manifest = $archive->inspect($path);
    $assert($manifest['format_version'] === 1 && isset($manifest['system_version']), 'Manifest lacks format or application version.');
    $assert(!array_key_exists('storage/do-not-export.txt', $manifest['files']), 'Unexpected private file in the backup.');
    $weekly = 'weekly-' . gmdate('o-\WW') . '.zip';
    $assert(count($archive->listing()) === 2, 'Expected one daily and one weekly archive in the listing.');
    $assert(hash_file('sha256', $path) === hash_file('sha256', $archive->path($weekly)), 'Weekly is not a copy of the daily archive.');
    $reject(static fn() => $archive->path('../' . $name), 'Neplatný název');
    $reject(static fn() => $archive->restore($path, static fn() => $db, $base . '/rejected'), 'musí být prázdná');
    $assert(!file_exists($base . '/rejected'), 'Refused restore wrote files.');

    // Older CMS release, using the same stable archive reader.
    $legacy = $base . '/legacy.zip';
    copy($path, $legacy);
    $zip = new ZipArchive();
    $assert($zip->open($legacy) === true, 'Test archive could not be opened.');
    $manifest['system_version'] = 'v_1.0.0';
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $zip->close();
    $recovered = $archive->restore($legacy, static fn() => $connect($target), $base . '/recovered');
    $assert($recovered['system_version'] === 'v_1.0.0', 'Older application version was not accepted.');
    $restored = $connect($target);
    $assert($restored->query('SELECT title, HEX(payload) FROM parent WHERE id > 2')->fetch(PDO::FETCH_NUM) === ['Jívová', '00FFA2'], 'Restored DB values differ.');
    $assert($restored->query('SELECT CONCAT(id, ":", parent_id) FROM child')->fetchColumn() === '7:18446744073709551615', 'Restored references or bigint differ.');
    $assert($restored->query('SELECT title FROM parent WHERE id = 2')->fetchColumn() === null, 'NULL was not preserved.');
    $assert(file_get_contents($base . '/recovered/media/2026/photo.bin') === "\x00\xFF\xA2", 'Media differs.');
    $assert(file_get_contents($base . '/recovered/templates/theme.txt') === 'Vlastní šablona', 'Theme asset differs.');
    $assert(file_get_contents($base . '/recovered/active-theme-key.txt') === 'test-theme', 'Active theme differs.');

    $damaged = $base . '/damaged.zip';
    copy($path, $damaged);
    $zip->open($damaged);
    $zip->addFromString('storage/media/2026/photo.bin', 'bad');
    $zip->close();
    $reject(static fn() => $archive->inspect($damaged), 'Kontrolní součet');

    $rotationDir = $base . '/rotation';
    mkdir($rotationDir);
    $rotation = new BackupArchive($base . '/storage', $rotationDir);
    $older = $rotationDir . '/auto-20000101-000000-0123456789.zip';
    $uploaded = $rotationDir . '/upload-20000101-000000-0123456789.zip';
    $beforeRestore = $rotationDir . '/before-restore-20000101-000000-0123456789.zip';
    foreach ([$older, $uploaded, $beforeRestore] as $copy) {
        $assert(copy($path, $copy), 'Could not set up archive rotation fixture.');
    }
    $oldWeeks = [];
    for ($week = 1; $week <= 4; $week++) {
        $oldWeeks[] = $rotationDir . '/weekly-' . gmdate('o-\WW', strtotime("-$week weeks")) . '.zip';
    }
    foreach ($oldWeeks as $oldWeek) {
        $assert(copy($path, $oldWeek), 'Could not set up weekly rotation fixture.');
    }
    $db->exec('CREATE VIEW unsupported_backup_view AS SELECT id FROM parent');
    $reject(static fn() => $rotation->createDaily($db), 'bez databázových pohledů');
    $db->exec('DROP VIEW unsupported_backup_view');
    $assert(is_file($older) && count(array_filter($oldWeeks, 'is_file')) === 4, 'A failed backup removed an existing archive.');

    $corruptToday = $rotationDir . '/' . $name;
    $assert(copy($damaged, $corruptToday), 'Could not set up a damaged replacement.');
    $reject(static fn() => $rotation->createDaily($db), 'Kontrolní součet');
    $assert(is_file($older), 'A damaged replacement removed the preceding archive.');
    unlink($corruptToday);

    $replacement = $rotation->createDaily($db);
    $assert(is_string($replacement), 'Rotation did not create a replacement archive.');
    $rotation->inspect($rotation->path($replacement));
    $assert(!is_file($older) && is_file($uploaded) && is_file($beforeRestore), 'Rotation removed the wrong archives.');
    $assert(is_file($rotation->path($weekly)) && !is_file($oldWeeks[3])
        && count(array_filter($oldWeeks, 'is_file')) === 3, 'Weekly rotation did not retain the current and three preceding weeks.');
    $weeklyHash = hash_file('sha256', $rotation->path($weekly));
    $assert(copy($path, $older), 'Could not set up interrupted rotation.');
    $assert($rotation->createDaily($db) === null && !is_file($older)
        && is_file($rotation->path($replacement)), 'Rotation retry did not retain the verified daily backup.');
    $assert(hash_file('sha256', $rotation->path($weekly)) === $weeklyHash, 'Rotation retry changed the weekly archive.');

    $zip->open($damaged);
    $manifest['format_version'] = 999;
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $zip->close();
    $reject(static fn() => $archive->inspect($damaged), 'není podporovaná');

    $liveArchive = new BackupArchive($base . '/storage', $base . '/storage/backups');
    $liveName = $liveArchive->createDaily($db);
    mkdir($base . '/storage/cache');
    mkdir($base . '/storage/published');
    mkdir($base . '/public/assets/generated', 0755, true);
    file_put_contents($base . '/storage/published/index.html', 'Current published output');
    file_put_contents($base . '/storage/media/2026/photo.bin', 'New media');
    file_put_contents($base . '/storage/media/2026/remove.bin', 'Added since backup');
    $db->exec("UPDATE parent SET title = 'New title' WHERE id = 2");
    $db->exec("UPDATE users SET password_hash = 'new-password' WHERE id = 1");
    $restore = new LiveRestore($base, $liveArchive);

    $db->exec("UPDATE sites SET domain = 'https://another.test'");
    $reject(static fn() => $restore->run($liveName, $db, 1, static fn() => true), 'patří k jinému webu');
    $assert($db->query('SELECT domain FROM sites')->fetchColumn() === 'https://another.test', 'Wrong-site restore changed data.');
    $db->exec("UPDATE sites SET domain = 'https://site.test'");

    $reject(static fn() => $restore->run($liveName, $db, 1, static fn() => false), 'Publikace obnoveného webu selhala');
    $assert($db->query('SELECT title FROM parent WHERE id = 2')->fetchColumn() === 'New title', 'Failed restore changed database.');
    $assert(file_get_contents($base . '/storage/media/2026/photo.bin') === 'New media', 'Failed restore changed files.');
    $assert(file_get_contents($base . '/storage/published/index.html') === 'Current published output', 'Failed restore changed publication.');
    $assert(!file_exists($base . '/storage/.backup-restore.pending'), 'Handled failure left the installation in maintenance.');

    $safety = $restore->run($liveName, $db, 1, static function (int $siteId, int $userId) use ($base): bool {
        return $siteId === 1 && $userId === 1
            && file_put_contents($base . '/storage/published/index.html', 'Restored output') !== false;
    });
    $assert($db->query('SELECT title FROM parent WHERE id = 2')->fetchColumn() === null, 'Live restore did not replace database rows.');
    $assert($db->query('SELECT password_hash FROM users')->fetchColumn() === 'new-password', 'Live restore changed a current login.');
    $assert(file_get_contents($base . '/storage/media/2026/photo.bin') === "\x00\xFF\xA2", 'Live restore did not replace media.');
    $assert(!file_exists($base . '/storage/media/2026/remove.bin'), 'Newer media survived the snapshot.');
    $assert(file_get_contents($base . '/storage/published/index.html') === 'Restored output', 'Restored site was not published.');
    $assert(str_starts_with($safety, 'before-restore-') && is_file($liveArchive->path($safety)), 'Pre-restore archive is missing.');
    $liveArchive->delete($liveName);
    $reject(static fn() => $liveArchive->path($liveName), 'nebyla nalezena');
    $assert(is_file($liveArchive->path($safety)), 'Deleting a backup also removed the safety archive.');

    $log = new BackupRunLog($base . '/logs');
    $assert($log->read('2000-01-01', 1) === ['entries' => [], 'truncated' => false], 'Unexpected log for an unused date.');
    $log->record(['daily' => $replacement, 'weekly' => $weekly, 'created_daily' => $replacement]);
    $log->record(null);
    $logs = $log->read(gmdate('Y-m-d'), 1);
    $assert($logs['truncated'] && $logs['entries'][0]['status'] === 'failed', 'Log order or limit is incorrect.');
    $logs = $log->read(gmdate('Y-m-d'), 2);
    $assert(!$logs['truncated'] && $logs['entries'][1]['weekly'] === $weekly
        && $logs['entries'][1]['created_daily'], 'Successful run is missing from logs.');
    echo "PASS: daily and weekly rotation, backup logs, format v1, isolated restore, live restore and rollback, safety archive and exact deletion.\n";
} finally {
    foreach ($created as $schema) {
        $admin->exec("DROP DATABASE `$schema`");
    }
    if (is_dir($base)) {
        RestoreLock::guard($base . '/storage')->release();
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($base);
    }
}
