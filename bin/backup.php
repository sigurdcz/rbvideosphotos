<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Services\Backup\BackupArchive;
use App\Services\Backup\BackupRunLog;

Env::load($root . '/.env');
$command = $argv[1] ?? 'daily';
$log = new BackupRunLog($root . '/storage/logs');

try {
    switch ($command) {
        case 'daily':
            try {
                $backupRestoreLock = \App\Services\Backup\RestoreLock::guard($root . '/storage');
                $archive = new BackupArchive($root . '/storage', $root . '/storage/backups');
                $result = $archive->runScheduled(Database::createConnection());
            } catch (Throwable $error) {
                try {
                    $log->record(null);
                } catch (Throwable $logError) {
                    fwrite(STDERR, $logError->getMessage() . PHP_EOL);
                }
                throw $error;
            }
            echo 'Denní: ' . $result['daily'] . PHP_EOL . 'Týdenní: ' . $result['weekly'] . PHP_EOL;
            $log->record($result);
            break;
        case 'check':
            $archive = new BackupArchive($root . '/storage', $root . '/storage/backups');
            $manifest = $archive->inspect($argv[2] ?? '');
            unset($manifest['files']);
            echo json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
            break;
        case 'restore':
            $archive = new BackupArchive($root . '/storage', $root . '/storage/backups');
            $file = $argv[2] ?? '';
            $requestedStorage = $argv[3] ?? '';
            if ($file === '' || $requestedStorage === '') {
                throw new RuntimeException('Pro obnovu zadejte cestu k ověřenému ZIPu a nový cílový adresář.');
            }
            $parent = realpath(dirname($requestedStorage));
            $basename = basename($requestedStorage);
            if ($parent === false || $basename === '.' || $basename === '..') {
                throw new RuntimeException('Rodič cílového adresáře musí existovat.');
            }
            $destination = $parent . DIRECTORY_SEPARATOR . $basename;
            $webRoot = realpath($root);
            $normalize = static fn(string $path): string => strtolower(str_replace('\\', '/', $path)) . '/';
            if ($webRoot === false || str_starts_with($normalize($destination), $normalize($webRoot))) {
                throw new RuntimeException('Obnovené soubory musí být mimo strom běžící instalace.');
            }
            $connect = static function (): PDO {
                $host = getenv('BACKUP_RESTORE_DB_HOST');
                $port = getenv('BACKUP_RESTORE_DB_PORT') ?: '3306';
                $name = getenv('BACKUP_RESTORE_DB_NAME');
                $user = getenv('BACKUP_RESTORE_DB_USER');
                $password = getenv('BACKUP_RESTORE_DB_PASS');
                if (!$host || !$name || !$user || $password === false
                    || !preg_match('/\A[A-Za-z0-9._:-]+\z/', $host) || !ctype_digit($port)
                    || !preg_match('/\A[A-Za-z0-9_]+\z/', $name)
                    || strcasecmp($name, (string) Config::get('database', 'dbname')) === 0) {
                    throw new RuntimeException('Nastavte BACKUP_RESTORE_DB_* pro jinou prázdnou databázi.');
                }
                return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                ]);
            };
            $manifest = $archive->restore($file, $connect, $destination);
            echo "Obnovena databáze a soubory ze systému {$manifest['system_version']} (formát {$manifest['format_version']}).\n";
            break;
        default:
            fwrite(STDERR, "Použití: php bin/backup.php daily | check ARCHIV.zip | restore ARCHIV.zip NOVÝ_ADRESÁŘ\n");
            exit(2);
    }
} catch (Throwable $error) {
    if ($error instanceof PDOException) {
        fwrite(STDERR, 'Databázová operace zálohy selhala (' . $error->getCode() . ").\n");
    } else {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
    }
    exit(1);
}
