<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\Backup\BackupArchive;
use RuntimeException;

final class BackupController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $entries = [];
        $archiveError = null;
        try {
            $entries = $this->archive()->listing();
        } catch (RuntimeException $error) {
            $archiveError = $error->getMessage();
        }
        $this->view('backups/index', ['pageTitle' => 'Zálohy', 'entries' => $entries, 'archiveError' => $archiveError]);
    }

    public function upload(): void
    {
        $this->requireAdmin();
        $this->csrfCheck();
        $file = $_FILES['archive'] ?? [];
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
            $this->flash('error', 'ZIP se nepodařilo nahrát. Zkontrolujte soubor a limit velikosti na serveru.');
            $this->redirect('/admin/backups');
        }
        session_write_close();
        try {
            $name = $this->archive()->upload($file['tmp_name']);
            $this->flash('success', 'Ověřená záloha byla uložena jako ' . $name . '.');
        } catch (RuntimeException | \JsonException $error) {
            $this->flash('error', $error->getMessage());
        }
        $this->redirect('/admin/backups');
    }

    public function download(): void
    {
        $this->requireAdmin();
        $name = $_GET['file'] ?? '';
        try {
            $path = $this->archive()->path(is_string($name) ? $name : '');
            $stream = fopen($path, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Zálohu nelze otevřít.');
            }
        } catch (RuntimeException) {
            http_response_code(404);
            echo 'Záloha není dostupná.';
            return;
        }
        session_write_close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: no-store, private');
        $stat = fstat($stream);
        if ($stat !== false) {
            header('Content-Length: ' . $stat['size']);
        }
        fpassthru($stream);
        fclose($stream);
    }

    private function archive(): BackupArchive
    {
        return new BackupArchive(BASE_PATH . '/storage', BASE_PATH . '/storage/backups');
    }
}
