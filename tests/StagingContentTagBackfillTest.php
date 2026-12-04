<?php

declare(strict_types=1);

use App\Core\Env;
use App\Services\ApplicationCompatibleMigrationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Env::load($root . '/.env');
$name = 'rbvp_backfill_test_' . bin2hex(random_bytes(6));
$pdo = new PDO(
    'mysql:host=' . Env::get('DB_HOST') . ';port=' . Env::get('DB_PORT', '3306') . ';charset=utf8mb4',
    Env::get('DB_USER'),
    Env::get('DB_PASS'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
try {
    $pdo->exec("USE `$name`");
    $pdo->exec('CREATE TABLE sites (id INT PRIMARY KEY)');
    $pdo->exec('CREATE TABLE blog_posts (id INT PRIMARY KEY, site_id INT, slug VARCHAR(100), tags JSON)');
    $pdo->exec('CREATE TABLE portfolio_entries (
        id INT PRIMARY KEY, site_id INT, slug VARCHAR(100), content_type VARCHAR(16), tags JSON,
        status VARCHAR(16) NOT NULL DEFAULT "published"
    )');
    $pdo->exec('CREATE TABLE media (id INT PRIMARY KEY, site_id INT, original_filename VARCHAR(100), mime_type VARCHAR(100), tags JSON)');
    $pdo->exec('CREATE TABLE blog_media (media_id INT, blog_post_id INT)');
    $pdo->exec('CREATE TABLE portfolio_media (media_id INT, portfolio_id INT)');
    $pdo->exec('INSERT INTO sites VALUES (2), (3)');
    $pdo->exec("INSERT INTO blog_posts VALUES
        (1, 2, 'jak-vybrat-misto-na-foceni', NULL), (2, 2, 'already-cleared', '[]'), (3, 3, 'other-site', NULL)");
    $pdo->exec("INSERT INTO portfolio_entries (id, site_id, slug, content_type, tags) VALUES
        (1, 2, 'kamila-a-matej', 'photo', NULL)");
    $pdo->exec("INSERT INTO media VALUES (1, 2, 'weare5.jpg', 'image/jpeg', NULL)");

    $_ENV['DB_NAME'] = $name;
    $_ENV['APP_URL'] = 'https://rbvideosphotos.cz';
    $migration = '136_tag_existing_staging_content.sql';
    $service = new ApplicationCompatibleMigrationService();
    if ($service->apply($migration) !== 'skipped-outside-staging') {
        throw new RuntimeException('Expected an explicit skip outside staging.');
    }

    $_ENV['APP_URL'] = 'https://staging.rbvideosphotos.cz';
    $report = json_decode($service->apply($migration), true, 512, JSON_THROW_ON_ERROR);
    $expected = [
        'blog_posts' => ['Focení', 'Tipy'],
        'portfolio_entries' => ['Svatba', 'Fotografie'],
        'media' => ['O nás', 'Tým'],
    ];
    foreach ($expected as $type => $tags) {
        if ($report['results'][$type]['changed'] !== 1 || $report['results'][$type]['sample_tags'] !== $tags) {
            throw new RuntimeException('Wrong first-pass result for ' . $type);
        }
    }
    $repeated = json_decode($service->apply($migration), true, 512, JSON_THROW_ON_ERROR);
    if (array_sum(array_column($repeated['results'], 'changed')) !== 0
        || $repeated['results']['blog_posts']['cleared'] !== 1
        || (int)$pdo->query('SELECT COUNT(*) FROM blog_posts WHERE site_id = 3 AND tags IS NULL')->fetchColumn() !== 1) {
        throw new RuntimeException('Repeat changed existing, cleared or unrelated tags.');
    }
    echo "PASS: staging-only backfill, counts, saved labels, explicit empty lists and repeatability.\n";

    $couples = '137_tag_staging_wedding_couple_galleries.sql';
    $_ENV['APP_URL'] = 'https://rbvideosphotos.cz';
    if ($service->apply($couples) !== 'skipped-outside-staging') {
        throw new RuntimeException('Couple tag migration must skip outside staging.');
    }

    $insert = $pdo->prepare('INSERT INTO portfolio_entries (id, site_id, slug, content_type, tags) VALUES (?, ?, ?, ?, ?)');
    $reviewed = [
        'aneta-a-martin', 'lenka-a-lukas', 'marie-a-miroslav', 'martina-a-jaroslav',
        'simona-a-michal', 'lubos-a-iva', 'lucie-a-jarek', 'svatba-obilne-pole',
        'svatba-cihlova-zed', 'svatba-lesni-kour', 'svatba-auta-doprovod', 'svatba-priprava-a-detail',
    ];
    foreach ($reviewed as $index => $slug) {
        $insert->execute([$index + 2, 2, $slug, 'photo', $index === 0 ? '["páry","Svatba"]' : '["Svatba"]']);
    }
    $insert->execute([20, 2, 'svatebni-klip', 'video', '["Svatba"]']);
    $insert->execute([21, 3, 'kamila-a-matej', 'photo', '["Svatba"]']);
    $_ENV['APP_URL'] = 'https://staging.rbvideosphotos.cz';
    $report = json_decode($service->apply($couples), true, 512, JSON_THROW_ON_ERROR);
    $rerun = json_decode($service->apply($couples), true, 512, JSON_THROW_ON_ERROR);
    $tagLists = $pdo->query('SELECT id, tags FROM portfolio_entries')->fetchAll(PDO::FETCH_KEY_PAIR);
    $read = static fn(int $id): array => json_decode($tagLists[$id], true, 32, JSON_THROW_ON_ERROR);
    if ($report['reviewed_galleries'] !== 13 || count($report['updated_slugs']) !== 12
        || $rerun['updated_slugs'] !== [] || $read(1) !== ['Svatba', 'Fotografie', 'Páry']
        || $read(2) !== ['páry', 'Svatba'] || $read(20) !== ['Svatba'] || $read(21) !== ['Svatba']) {
        throw new RuntimeException('Couple tag migration failed to preserve the existing lists and scope.');
    }
    echo "PASS: stage-only couple portraits, exact additive update and repeatability.\n";

    $topics = '138_tag_staging_photo_themes.sql';
    $_ENV['APP_URL'] = 'https://rbvideosphotos.cz';
    if ($service->apply($topics) !== 'skipped-outside-staging') {
        throw new RuntimeException('Photo themes must skip outside staging.');
    }
    $otherPortraits = [
        'lea-foceni-pro-ritualni-saty', 'rodina-levandulove-pole', 'rodina-na-louce', 'tehotenske-ocekavani',
        'modelka-boho-a-kvetiny', 'modelka-mestska-editorialni', 'modelka-cafe-a-cervene-saty',
        'modelka-alternativni-gothic', 'modelka-boudoir-interier',
    ];
    foreach ($otherPortraits as $index => $slug) {
        $insert->execute([$index + 30, 2, $slug, 'photo', '["Fotografie"]']);
    }
    $_ENV['APP_URL'] = 'https://staging.rbvideosphotos.cz';
    $report = json_decode($service->apply($topics), true, 512, JSON_THROW_ON_ERROR);
    $rerun = json_decode($service->apply($topics), true, 512, JSON_THROW_ON_ERROR);
    $tagLists = $pdo->query('SELECT id, tags FROM portfolio_entries')->fetchAll(PDO::FETCH_KEY_PAIR);
    $read = static fn(int $id): array => json_decode($tagLists[$id], true, 32, JSON_THROW_ON_ERROR);
    if (count($report['updated_slugs']) !== 22 || $rerun['updated_slugs'] !== []
        || $read(1) !== ['Svatba', 'Fotografie', 'Páry', 'Focení v přírodě', 'Architektura']
        || $read(13) !== ['Svatba', 'Páry', 'Focení v přírodě', 'Zlatá hodina', 'Svatební detaily', 'Svatební přípravy']
        || $read(20) !== ['Svatba'] || $read(21) !== ['Svatba']) {
        throw new RuntimeException('Photo themes failed to preserve the existing lists and scope.');
    }
    echo "PASS: five staging-only photo themes, additive updates and repeatability.\n";

    $studio = '139_tag_staging_studio_gallery.sql';
    $_ENV['APP_URL'] = 'https://rbvideosphotos.cz';
    if ($service->apply($studio) !== 'skipped-outside-staging') {
        throw new RuntimeException('Studio tagging must skip outside staging.');
    }
    $insert->execute([39, 2, 'rodina-vanocni-studio', 'photo', '["Rodinné focení","Fotografie"]']);
    $_ENV['APP_URL'] = 'https://staging.rbvideosphotos.cz';
    $report = json_decode($service->apply($studio), true, 512, JSON_THROW_ON_ERROR);
    $rerun = json_decode($service->apply($studio), true, 512, JSON_THROW_ON_ERROR);
    $studioTags = json_decode($pdo->query('SELECT tags FROM portfolio_entries WHERE id = 39')->fetchColumn(), true, 32, JSON_THROW_ON_ERROR);
    if ($report['updated_slugs'] !== ['rodina-vanocni-studio'] || $rerun['updated_slugs'] !== []
        || $studioTags !== ['Rodinné focení', 'Fotografie', 'Ateliéry']) {
        throw new RuntimeException('Studio tagging must append exactly one label.');
    }
    echo "PASS: verified gallery retains its family and photography tags after studio tagging.\n";

    $release = '140_release_rb_content_tags.sql';
    $stageReport = json_decode($service->apply($release), true, 512, JSON_THROW_ON_ERROR);
    if ($stageReport['couples']['updated_slugs'] !== [] || $stageReport['themes']['updated_slugs'] !== []
        || $stageReport['studio']['updated_slugs'] !== []) {
        throw new RuntimeException('Release must preserve an already-tagged staging database.');
    }

    $pdo->exec('UPDATE portfolio_entries SET tags = NULL WHERE site_id = 2');
    $pdo->exec('UPDATE blog_posts SET tags = NULL WHERE id = 1');
    $pdo->exec('UPDATE media SET tags = NULL WHERE id = 1');
    $pdo->prepare('UPDATE portfolio_entries SET tags = ? WHERE id = 1')
        ->execute(['["Svatba","Fotografie","Redakční štítek"]']);
    $_ENV['APP_URL'] = 'https://rbvideosphotos.cz';
    $releaseReport = json_decode($service->apply($release), true, 512, JSON_THROW_ON_ERROR);
    $repeat = json_decode($service->apply($release), true, 512, JSON_THROW_ON_ERROR);
    $tagLists = $pdo->query('SELECT id, tags FROM portfolio_entries')->fetchAll(PDO::FETCH_KEY_PAIR);
    $read = static fn(int $id): array => json_decode($tagLists[$id], true, 32, JSON_THROW_ON_ERROR);
    if ($releaseReport['initial']['results']['blog_posts']['changed'] !== 1
        || $releaseReport['initial']['results']['media']['changed'] !== 1
        || count($releaseReport['couples']['updated_slugs']) !== 13
        || count($releaseReport['themes']['updated_slugs']) !== 22
        || $releaseReport['studio']['updated_slugs'] !== ['rodina-vanocni-studio']
        || $read(1) !== ['Svatba', 'Fotografie', 'Redakční štítek', 'Páry', 'Focení v přírodě', 'Architektura']
        || $read(21) !== ['Svatba'] || $repeat['themes']['updated_slugs'] !== []
        || $repeat['initial']['results']['portfolio_entries']['changed'] !== 0) {
        throw new RuntimeException('The production release must reproduce the verified additive policy.');
    }
    $_ENV['APP_URL'] = 'https://other.example.invalid';
    if ($service->apply($release) !== 'skipped-outside-rb-environments') {
        throw new RuntimeException('The release must skip other sites.');
    }
    echo "PASS: production release rehearsed, additive and repeatable, without touching another site.\n";
} finally {
    $pdo->exec("DROP DATABASE `$name`");
}
