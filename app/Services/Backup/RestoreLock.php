<?php

declare(strict_types=1);

namespace App\Services\Backup;

use RuntimeException;

final class RestoreLock
{
    private static ?self $request = null;
    private $handle;

    public function __construct(private string $storage)
    {
        $this->handle = fopen($storage . '/.backup-restore.lock', 'c');
        if ($this->handle === false) {
            throw new RuntimeException('Zámek obnovy nelze otevřít.');
        }
    }

    public static function guard(string $storage): self
    {
        if (self::$request !== null && self::$request->storage === $storage) {
            return self::$request;
        }
        $lock = new self($storage);
        if (!flock($lock->handle, LOCK_SH | LOCK_NB) || is_file($lock->marker())) {
            if (PHP_SAPI === 'cli') {
                throw new RuntimeException('Probíhá obnova webu nebo čeká na dokončení.');
            }
            http_response_code(503);
            header('Cache-Control: no-store');
            header('Retry-After: 60');
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Probíhá obnova webu. Zkuste to za chvíli.');
        }
        return self::$request = $lock;
    }

    public function exclusive(): void
    {
        if (!flock($this->handle, LOCK_EX | LOCK_NB) || is_file($this->marker())) {
            throw new RuntimeException('Web právě vyřizuje jiné požadavky. Zkuste obnovu znovu.');
        }
    }

    public function mark(string $workDir, string $safetyArchive): void
    {
        $content = json_encode(['work_dir' => basename($workDir), 'safety_archive' => $safetyArchive], JSON_THROW_ON_ERROR);
        if (file_put_contents($this->marker(), $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Stav obnovy nelze uložit.');
        }
    }

    public function finish(): void
    {
        if (!unlink($this->marker())) {
            throw new RuntimeException('Ochranu webu po obnově nelze ukončit.');
        }
    }

    public function release(): void
    {
        fclose($this->handle);
        if (self::$request === $this) {
            self::$request = null;
        }
    }

    private function marker(): string
    {
        return $this->storage . '/.backup-restore.pending';
    }
}
