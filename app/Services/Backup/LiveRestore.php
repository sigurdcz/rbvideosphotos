<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Logger;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class LiveRestore
{
    public function __construct(private string $root, private BackupArchive $archive) {}

    public function run(string $name, PDO $db, int $userId, callable $publish): string
    {
        $storage = $this->root . '/storage';
        $lock = RestoreLock::guard($storage);
        $work = $storage . '/backups/restore-' . bin2hex(random_bytes(10));
        if (!mkdir($work, 0700)) {
            throw new RuntimeException('Pracovní adresář obnovy nelze vytvořit.');
        }
        $swapped = [];
        $preserveWork = false;
        try {
            $database = $this->archive->prepareRestore($name, $work . '/incoming');
            $lock->exclusive();
            $safety = $this->archive->createBeforeRestore($db);
            $dirs = ['storage/published', 'public/assets/generated', 'storage/cache/security_txt'];
            foreach ($dirs as $index => $path) {
                if (!mkdir($work . '/new-' . $index, 0755)) {
                    throw new RuntimeException('Nelze připravit výstup publikace.');
                }
            }
            foreach (['media', 'templates'] as $directory) {
                $candidate = $work . '/incoming/' . $directory;
                if (!is_dir($candidate) && !mkdir($candidate, 0700)) {
                    throw new RuntimeException('Nelze připravit soubory webu.');
                }
            }

            $lock->mark($work, $safety);
            $preserveWork = true;
            $db->beginTransaction();
            $commitAttempted = false;
            try {
                $input = fopen($database, 'rb');
                if ($input === false) {
                    throw new RuntimeException('Připravený databázový výpis nelze otevřít.');
                }
                try {
                    (new DatabaseSnapshot())->replace($db, $input);
                } finally {
                    fclose($input);
                }
                foreach (BackupArchive::STORAGE_ITEMS as $index => $item) {
                    $this->swap($storage . '/' . $item, $work . '/incoming/' . $item, $work . '/old-storage-' . $index, $swapped);
                }
                foreach ($dirs as $index => $path) {
                    $this->swap($this->root . '/' . $path, $work . '/new-' . $index, $work . '/old-output-' . $index, $swapped);
                }
                $siteId = (int) $db->query('SELECT id FROM sites ORDER BY id LIMIT 1')->fetchColumn();
                if (!$publish($siteId, $userId)) {
                    throw new RuntimeException('Publikace obnoveného webu selhala.');
                }
                $commitAttempted = true;
                $db->commit();
            } catch (Throwable $failure) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                } elseif ($commitAttempted) {
                    throw new RuntimeException('Výsledek uložení nelze potvrdit. Web zůstává uzamčený.', 0, $failure);
                }
                $this->rollBackFiles($swapped);
                $lock->finish();
                $preserveWork = false;
                throw $failure;
            }
            $lock->finish();
            $preserveWork = false;
            return $safety;
        } finally {
            if (!$preserveWork) {
                try {
                    $this->removeWorkDirectory($work);
                } catch (RuntimeException) {
                    Logger::warning('backup', 'Restore temporary directory cleanup failed', ['directory' => basename($work)]);
                }
            }
        }
    }

    private function swap(string $target, string $prepared, string $previous, array &$swapped): void
    {
        if (is_link($target) || is_link(dirname($target))) {
            throw new RuntimeException('Obnova narazila na nepodporovaný odkaz v souborech webu.');
        }
        $existed = file_exists($target);
        if ($existed && !rename($target, $previous)) {
            throw new RuntimeException('Původní soubory nelze zabezpečit.');
        }
        $swapped[] = [$target, $prepared, $existed ? $previous : null];
        if (file_exists($prepared) && !rename($prepared, $target)) {
            throw new RuntimeException('Připravené soubory nelze nasadit.');
        }
    }

    private function rollBackFiles(array $swapped): void
    {
        foreach (array_reverse($swapped) as [$target, $prepared, $previous]) {
            if (file_exists($target) && !rename($target, $prepared)) {
                throw new RuntimeException('Obnovu souborů nelze vrátit. Web zůstává uzamčený.');
            }
            if ($previous !== null && !rename($previous, $target)) {
                throw new RuntimeException('Původní soubory nelze vrátit. Web zůstává uzamčený.');
            }
        }
    }

    private function removeWorkDirectory(string $work): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if (!($item->isDir() && !$item->isLink() ? rmdir($path) : unlink($path))) {
                throw new RuntimeException('Dočasný soubor obnovy nelze odstranit.');
            }
        }
        if (!rmdir($work)) {
            throw new RuntimeException('Dočasný adresář obnovy nelze odstranit.');
        }
    }
}
