<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Repositories\ContentTagRepository;
use App\Repositories\SiteRepository;
use InvalidArgumentException;

final class ContentTagController extends Controller
{
    public function edit(array $params): void
    {
        $this->requireAuth();
        $this->show($params, false);
    }

    public function update(array $params): void
    {
        $this->requireAuth();
        $this->csrfCheck();
        $this->show($params, true);
    }

    private function show(array $params, bool $save): void
    {
        $type = $params['type'];
        $id = filter_var($params['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $site = (new SiteRepository())->findFirst();
        $repo = new ContentTagRepository();
        $item = $id && $site && ContentTagRepository::supports($type)
            ? $repo->find((int)$site['id'], $type, $id)
            : null;
        if ($item === null) {
            http_response_code(404);
            echo 'Položka nebyla nalezena.';
            return;
        }

        $back = match ($type) {
            'articles' => '/admin/blog/edit?id=' . $id,
            'portfolio' => '/admin/portfolio/edit?id=' . $id,
            'media' => '/admin/media#media-' . $id,
        };
        $action = "/admin/tags/$type/$id";
        $tagsText = implode("\n", $item['tags']);
        $error = null;
        if ($save) {
            try {
                if (!isset($_POST['tags']) || !is_string($_POST['tags']) || strlen($_POST['tags']) > 8192) {
                    throw new InvalidArgumentException('Neplatný seznam štítků.');
                }
                $tagsText = $_POST['tags'];
                $lines = preg_split('/\R/u', $tagsText);
                if ($lines === false) {
                    throw new InvalidArgumentException('Neplatný text štítků.');
                }
                $tags = array_values(array_filter($lines, static fn(string $line): bool => trim($line) !== ''));
                if ($repo->replace((int)$site['id'], $type, $id, $tags) === null) {
                    http_response_code(404);
                    echo 'Položka byla mezitím smazána.';
                    return;
                }
                $this->flash('success', 'Štítky byly uloženy.');
                $this->redirect($action);
            } catch (InvalidArgumentException $e) {
                http_response_code(422);
                $error = $e->getMessage();
            }
        }

        $data = compact('item', 'back', 'action', 'tagsText');
        if ($error !== null) {
            $data['error'] = $error;
        }
        $this->view('tags/form', $data);
    }
}
