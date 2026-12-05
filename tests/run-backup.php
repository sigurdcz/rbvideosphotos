<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Services\Backup\BackupArchive;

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
    $db->exec("INSERT INTO parent VALUES (18446744073709551615, 'Jívová', UNHEX('00FFA2')), (2, NULL, NULL)");
    $db->exec('INSERT INTO child VALUES (7, 18446744073709551615)');

    $archive = new BackupArchive($base . '/storage', $base . '/archives');
    $name = $archive->createDaily($db);
    $assert(is_string($name) && $archive->createDaily($db) === null, 'Expected one automatic archive in the UTC day.');
    $path = $archive->path($name);
    $manifest = $archive->inspect($path);
    $assert($manifest['format_version'] === 1 && isset($manifest['system_version']), 'Manifest lacks format or application version.');
    $assert(!array_key_exists('storage/do-not-export.txt', $manifest['files']), 'Unexpected private file in the backup.');
    $assert(count($archive->listing()) === 1, 'Backup missing from listing.');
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
    $zip->open($damaged);
    $manifest['format_version'] = 999;
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $zip->close();
    $reject(static fn() => $archive->inspect($damaged), 'není podporovaná');
    echo "PASS: daily backup, manifest, archive validation, v1 compatibility and isolated database/files restore.\n";
} finally {
    foreach ($created as $schema) {
        $admin->exec("DROP DATABASE `$schema`");
    }
    if (is_dir($base)) {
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
