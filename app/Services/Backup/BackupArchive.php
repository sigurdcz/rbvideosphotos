<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Version;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class BackupArchive
{
    private const FORMAT = 1;
    private const DATABASE = 'database.jsonl';
    private const MANIFEST = 'manifest.json';
    private const NAME_SUFFIX = '-[0-9]{8}-[0-9]{6}-[a-f0-9]{10}\.zip';
    private const WEEKLY_NAME = 'weekly-[0-9]{4}-W(?:0[1-9]|[1-4][0-9]|5[0-3])\.zip';
    private const WEEKLY_LIMIT = 4;
    public const STORAGE_ITEMS = ['media', 'templates', 'active-theme-key.txt'];
    private const MAX_MANIFEST_BYTES = 16 * 1024 * 1024;
    private const MAX_EXPANDED_BYTES = 50 * 1024 * 1024 * 1024;

    public function __construct(private string $storage, private string $directory)
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Pro zálohy zapněte PHP rozšíření zip.');
        }
    }

    public function createDaily(PDO $db): ?string
    {
        return $this->runScheduled($db)['created_daily'];
    }

    /** @return array{created_daily: ?string, daily: string, weekly: string} */
    public function runScheduled(PDO $db): array
    {
        $lock = $this->lockDaily();
        try {
            $entries = scandir($this->directory, SCANDIR_SORT_DESCENDING);
            if ($entries === false) {
                throw new RuntimeException('Archiv záloh nelze přečíst.');
            }
            $automatic = array_filter($entries, static fn(string $name): bool =>
                preg_match('/\Aauto' . self::NAME_SUFFIX . '\z/', $name) === 1
            );
            $now = time();
            $prefix = 'auto-' . gmdate('Ymd', $now) . '-';
            $today = array_filter($automatic, static fn(string $name): bool => str_starts_with($name, $prefix));
            $retained = reset($today);
            if ($retained === false) {
                $created = $this->create($db, 'auto', $now);
                $retained = $created;
            } else {
                $created = null;
                // Retry interrupted cleanup only after checking the archive that will remain.
                $this->inspect($this->path($retained), count($automatic) > 1);
            }
            $weekly = 'weekly-' . gmdate('o-\WW', $now) . '.zip';
            $weeklyArchives = array_values(array_filter($entries, static fn(string $name): bool =>
                preg_match('/\A' . self::WEEKLY_NAME . '\z/', $name) === 1
            ));
            if (!in_array($weekly, $weeklyArchives, true)) {
                $this->copyWeekly($retained, $weekly);
            } else {
                $this->inspect($this->path($weekly), count($weeklyArchives) > self::WEEKLY_LIMIT);
            }
            $olderWeekly = array_values(array_diff($weeklyArchives, [$weekly]));
            $expiredWeekly = array_slice($olderWeekly, self::WEEKLY_LIMIT - 1);
            foreach ($expiredWeekly as $name) {
                $this->removeArchive($name);
            }
            foreach ($automatic as $name) {
                if ($name !== $retained) {
                    $this->removeArchive($name);
                }
            }
            return ['created_daily' => $created, 'daily' => $retained, 'weekly' => $weekly];
        } finally {
            fclose($lock);
        }
    }

    private function copyWeekly(string $daily, string $weekly): void
    {
        $partial = $this->directory . '/' . $weekly . '.' . bin2hex(random_bytes(5)) . '.part';
        try {
            if (!copy($this->path($daily), $partial)) {
                throw new RuntimeException('Denní zálohu nelze zkopírovat do týdenního archivu.');
            }
            $this->inspect($partial);
            if (!chmod($partial, 0600) || !rename($partial, $this->directory . '/' . $weekly)) {
                throw new RuntimeException('Týdenní archiv nelze uložit.');
            }
        } finally {
            if (is_file($partial) && !unlink($partial)) {
                throw new RuntimeException('Rozpracovaný týdenní archiv nelze odstranit.');
            }
        }
    }

    /** @return resource */
    private function lockDaily()
    {
        $this->ensureDirectory($this->directory);
        $lock = fopen($this->directory . '/.daily.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Zámek zálohování nelze otevřít.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException('Zálohování již běží nebo nelze získat zámek.');
        }
        return $lock;
    }

    public function createBeforeRestore(PDO $db): string
    {
        $this->ensureDirectory($this->directory);
        return $this->create($db, 'before-restore');
    }

    private function create(PDO $db, string $kind, ?int $timestamp = null): string
    {
        $name = $kind . '-' . gmdate('Ymd-His', $timestamp) . '-' . bin2hex(random_bytes(5)) . '.zip';
        $partial = $this->directory . '/' . $name . '.part';
        $database = $partial . '.db';
        try {
            (new DatabaseSnapshot())->write($db, $database);
            $files = [self::DATABASE => $database];
            foreach (['media', 'templates'] as $root) {
                $path = $this->storage . '/' . $root;
                if (is_link($path)) {
                    throw new RuntimeException('Adresář zálohy je symbolický odkaz.');
                }
                if (!is_dir($path)) {
                    continue;
                }
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    if ($file->isLink() || !$file->isFile()) {
                        throw new RuntimeException('Záloha médií narazila na odkaz nebo nestandardní soubor.');
                    }
                    $relative = str_replace(DIRECTORY_SEPARATOR, '/', $iterator->getSubPathname());
                    $files['storage/' . $root . '/' . $relative] = $file->getPathname();
                }
            }
            $theme = $this->storage . '/active-theme-key.txt';
            if (is_link($theme)) {
                throw new RuntimeException('Soubor aktivní šablony je symbolický odkaz.');
            }
            if (is_file($theme)) {
                $files['storage/active-theme-key.txt'] = $theme;
            }
            $archive = new ZipArchive();
            if ($archive->open($partial, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('ZIP se nepodařilo vytvořit.');
            }
            try {
                $manifest = [
                    'format' => 'seo-cms-backup',
                    'format_version' => self::FORMAT,
                    'system_version' => Version::APP,
                    'created_at' => gmdate(DATE_ATOM),
                    'files' => [],
                ];
                foreach ($files as $entry => $source) {
                    $hash = hash_file('sha256', $source);
                    $size = filesize($source);
                    if (!self::allowed($entry) || $hash === false || $size === false || !$archive->addFile($source, $entry)) {
                        throw new RuntimeException('Soubor nelze uložit do archivu.');
                    }
                    $manifest['files'][$entry] = ['bytes' => $size, 'sha256' => $hash];
                }
                if (!$archive->addFromString(self::MANIFEST, json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
                    throw new RuntimeException('Manifest se nepodařilo uložit.');
                }
            } finally {
                if (!$archive->close()) {
                    throw new RuntimeException('Zápis ZIPu selhal.');
                }
            }
            $this->inspect($partial, true);
            if (!chmod($partial, 0600) || !rename($partial, $this->directory . '/' . $name)) {
                throw new RuntimeException('Hotový archiv nelze uložit.');
            }
            return $name;
        } finally {
            foreach ([$database, $partial] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function upload(string $file): string
    {
        $this->ensureDirectory($this->directory);
        $name = 'upload-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.zip';
        $partial = $this->directory . '/' . $name . '.part';
        if (!move_uploaded_file($file, $partial)) {
            throw new RuntimeException('Nahraný soubor nelze uložit.');
        }
        try {
            $this->inspect($partial, true);
            if (!chmod($partial, 0600) || !rename($partial, $this->directory . '/' . $name)) {
                throw new RuntimeException('Ověřený archiv nelze uložit.');
            }
            return $name;
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }
    }

    public function path(string $name): string
    {
        if (!preg_match('/\A(?:(?:auto|upload|before-restore)' . self::NAME_SUFFIX . '|' . self::WEEKLY_NAME . ')\z/', $name)) {
            throw new RuntimeException('Neplatný název zálohy.');
        }
        $path = $this->directory . '/' . $name;
        if (is_link($this->directory) || is_link($path) || !is_file($path)) {
            throw new RuntimeException('Záloha nebyla nalezena.');
        }
        return $path;
    }

    public function delete(string $name): void
    {
        $lock = $this->lockDaily();
        try {
            $this->removeArchive($name);
        } finally {
            fclose($lock);
        }
    }

    private function removeArchive(string $name): void
    {
        if (!unlink($this->path($name))) {
            throw new RuntimeException('Zálohu se nepodařilo smazat.');
        }
    }

    public function listing(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }
        $entries = scandir($this->directory, SCANDIR_SORT_DESCENDING);
        if ($entries === false || is_link($this->directory)) {
            throw new RuntimeException('Archiv záloh nelze přečíst.');
        }
        $result = [];
        foreach ($entries as $name) {
            if (!str_ends_with($name, '.zip')) {
                continue;
            }
            try {
                $path = $this->path($name);
                $result[] = ['name' => $name, 'bytes' => filesize($path), 'manifest' => $this->inspect($path, false)];
            } catch (RuntimeException | \JsonException $error) {
                $result[] = ['name' => $name, 'error' => $error->getMessage()];
            }
        }
        return $result;
    }

    public function inspect(string $path, bool $verifyHashes = true): array
    {
        $zip = $this->open($path);
        try {
            return $this->readManifest($zip, $verifyHashes);
        } finally {
            $zip->close();
        }
    }

    public function restore(string $path, callable $connect, string $recoveryStorage): array
    {
        if (file_exists($recoveryStorage) || is_link($recoveryStorage)) {
            throw new RuntimeException('Cílový adresář obnovy už existuje.');
        }
        $zip = $this->open($path);
        try {
            $manifest = $this->readManifest($zip, true);
            $db = $connect();
            if ($db->query('SHOW FULL TABLES')->fetch(PDO::FETCH_NUM) !== false) {
                throw new RuntimeException('Cílová databáze musí být prázdná.');
            }
            $input = $zip->getStream(self::DATABASE);
            if ($input === false) {
                throw new RuntimeException('Databázový výpis nelze otevřít.');
            }
            try {
                (new DatabaseSnapshot())->restore($db, $input);
            } finally {
                fclose($input);
            }
            $this->extract($zip, $manifest, $recoveryStorage);
            return $manifest;
        } finally {
            $zip->close();
        }
    }

    public function prepareRestore(string $name, string $storage): string
    {
        $zip = $this->open($this->path($name));
        try {
            $manifest = $this->readManifest($zip, true);
            $this->extract($zip, $manifest, $storage, true);
            return $storage . '/' . self::DATABASE;
        } finally {
            $zip->close();
        }
    }

    private function extract(ZipArchive $zip, array $manifest, string $directory, bool $includeDatabase = false): void
    {
        $this->ensureDirectory($directory);
        foreach ($manifest['files'] as $entry => $info) {
            if ($entry === self::DATABASE && !$includeDatabase) {
                continue;
            }
            $relative = $entry === self::DATABASE ? $entry : substr($entry, strlen('storage/'));
            $destination = $directory . '/' . $relative;
            $this->ensureDirectory(dirname($destination));
            $input = $zip->getStream($entry);
            if ($input === false) {
                throw new RuntimeException('Položku ZIPu nelze otevřít.');
            }
            try {
                $out = fopen($destination, 'xb');
                if ($out === false) {
                    throw new RuntimeException('Soubor obnovy nelze vytvořit.');
                }
                try {
                    if (stream_copy_to_stream($input, $out) !== $info['bytes'] || !fflush($out)) {
                        throw new RuntimeException('Zápis souboru při obnově selhal.');
                    }
                } finally {
                    fclose($out);
                }
            } finally {
                fclose($input);
            }
        }
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Soubor není čitelný ZIP archiv.');
        }
        return $zip;
    }

    private function readManifest(ZipArchive $zip, bool $verifyHashes): array
    {
        $raw = $zip->getFromName(self::MANIFEST, self::MAX_MANIFEST_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_MANIFEST_BYTES) {
            throw new RuntimeException('Manifest chybí nebo překročil maximální velikost.');
        }
        $manifest = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (($manifest['format'] ?? null) !== 'seo-cms-backup') {
            throw new RuntimeException('ZIP není záloha SEO CMS.');
        }
        switch ($manifest['format_version'] ?? null) {
            case 1:
                if ($manifest['format_version'] !== 1) {
                    throw new RuntimeException('Neplatná verze formátu manifestu.');
                }
                $this->validateV1($zip, $manifest, $verifyHashes);
                break;
            default:
                throw new RuntimeException('Verze formátu zálohy není podporovaná.');
        }
        return $manifest;
    }

    private function validateV1(ZipArchive $zip, array $manifest, bool $verifyHashes): void
    {
        $files = $manifest['files'] ?? null;
        if (!is_array($files) || !isset($files[self::DATABASE]) || $zip->numFiles !== count($files) + 1
            || !is_string($manifest['system_version'] ?? null) || !is_string($manifest['created_at'] ?? null)) {
            throw new RuntimeException('Manifest zálohy je neúplný.');
        }
        $seen = [];
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $entry = $zip->statIndex($index);
            $name = $entry['name'] ?? '';
            $key = strtolower($name);
            if (isset($seen[$key])) {
                throw new RuntimeException('ZIP obsahuje duplicitní položku.');
            }
            $seen[$key] = true;
            if ($name === self::MANIFEST) {
                continue;
            }
            $info = $files[$name] ?? [];
            $checksum = $info['sha256'] ?? '';
            if (!self::allowed($name) || !is_int($info['bytes'] ?? null) || $info['bytes'] < 0
                || $info['bytes'] !== $entry['size'] || !is_string($checksum) || !preg_match('/\A[a-f0-9]{64}\z/', $checksum)
                || ($entry['encryption_method'] ?? null) !== ZipArchive::EM_NONE) {
                throw new RuntimeException('ZIP obsahuje nepovolený soubor nebo nesouhlasí s manifestem.');
            }
            $total += $info['bytes'];
            if ($total > self::MAX_EXPANDED_BYTES) {
                throw new RuntimeException('Rozbalená záloha překračuje maximální velikost.');
            }
            if ($verifyHashes) {
                $input = $zip->getStream($name);
                if ($input === false) {
                    throw new RuntimeException('Položku ZIPu nelze ověřit.');
                }
                try {
                    $hash = hash_init('sha256');
                    $size = hash_update_stream($hash, $input);
                    if ($size !== $info['bytes'] || !hash_equals($checksum, hash_final($hash))) {
                        throw new RuntimeException('Kontrolní součet položky ZIPu nesouhlasí.');
                    }
                } finally {
                    fclose($input);
                }
            }
        }
        foreach (array_keys($seen) as $path) {
            $ancestor = dirname($path);
            while ($ancestor !== '.') {
                if (isset($seen[$ancestor])) {
                    throw new RuntimeException('Soubor v ZIPu koliduje s adresářem.');
                }
                $ancestor = dirname($ancestor);
            }
        }
    }

    private static function allowed(string $entry): bool
    {
        if ($entry === self::DATABASE || $entry === 'storage/active-theme-key.txt') {
            return true;
        }
        if (!preg_match('~\Astorage/(?:media|templates)/[^\\x00-\\x1f\\\\:*?"<>|]+\z~u', $entry)) {
            return false;
        }
        foreach (explode('/', $entry) as $segment) {
            if (rtrim($segment, '. ') !== $segment || $segment === ''
                || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $segment)) {
                return false;
            }
        }
        return true;
    }

    private function ensureDirectory(string $path): void
    {
        if (is_link($path) || (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path))) {
            throw new RuntimeException('Adresář zálohy není dostupný.');
        }
    }
}
