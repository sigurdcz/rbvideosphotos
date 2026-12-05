<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Services\Backup\BackupArchive;
use App\Services\Backup\LiveRestore;
use App\Services\PublishService;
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

    public function confirm(): void
    {
        $this->requireAdmin();
        $action = $_GET['action'] ?? '';
        $name = $this->selectedName($_GET);
        try {
            if (!in_array($action, ['restore', 'delete'], true)) {
                throw new RuntimeException('Neplatná akce.');
            }
            $archive = $this->archive();
            $path = $archive->path($name);
            $manifest = $action === 'restore' ? $archive->inspect($path, false) : null;
        } catch (RuntimeException | \JsonException $error) {
            $this->flash('error', $error->getMessage());
            $this->redirect('/admin/backups');
        }
        $this->view('backups/confirm', [
            'pageTitle' => $action === 'restore' ? 'Obnovit ze zálohy' : 'Smazat zálohu',
            'action' => $action,
            'name' => $name,
            'manifest' => $manifest,
        ]);
    }

    public function delete(): void
    {
        $this->requireAdmin();
        $name = $this->confirmedName();
        try {
            $this->archive()->delete($name);
            $this->flash('success', 'Záloha byla smazána.');
        } catch (RuntimeException $error) {
            $this->flash('error', $error->getMessage());
        }
        $this->redirect('/admin/backups');
    }

    public function restore(): void
    {
        $this->requireAdmin();
        $name = $this->confirmedName();
        $userId = (int) Auth::user()['id'];
        session_write_close();
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }
        try {
            $service = new LiveRestore(BASE_PATH, $this->archive());
            $safety = $service->run($name, Database::getInstance(), $userId, static function (int $siteId, int $userId): bool {
                $result = (new PublishService())->publishSite($siteId, $userId);
                return $result['success'] ?? false;
            });
            $this->flash('success', 'Web byl obnoven a publikován. Záloha stavu před obnovou: ' . $safety);
        } catch (\Throwable $error) {
            Logger::error('backup', 'Live restore failed', ['type' => $error::class]);
            $this->flash('error', 'Obnova selhala. ' . ($error instanceof RuntimeException && !$error instanceof \PDOException
                ? $error->getMessage() : 'Zkontrolujte stav webu a provozní log.'));
        }
        $this->redirect('/admin/backups');
    }

    private function confirmedName(): string
    {
        $this->csrfCheck();
        $name = $this->selectedName($_POST);
        if ($name === '' || ($_POST['confirmed'] ?? null) !== '1') {
            $this->flash('error', 'Nejdřív operaci potvrďte.');
            $this->redirect('/admin/backups');
        }
        return $name;
    }

    private function selectedName(array $input): string
    {
        $name = $input['file'] ?? '';
        return is_string($name) ? $name : '';
    }

    private function archive(): BackupArchive
    {
        return new BackupArchive(BASE_PATH . '/storage', BASE_PATH . '/storage/backups');
    }
}
