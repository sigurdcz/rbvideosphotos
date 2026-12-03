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
        id INT PRIMARY KEY, site_id INT, slug VARCHAR(100), content_type VARCHAR(16), tags JSON
    )');
    $pdo->exec('CREATE TABLE media (id INT PRIMARY KEY, site_id INT, original_filename VARCHAR(100), mime_type VARCHAR(100), tags JSON)');
    $pdo->exec('CREATE TABLE blog_media (media_id INT, blog_post_id INT)');
    $pdo->exec('CREATE TABLE portfolio_media (media_id INT, portfolio_id INT)');
    $pdo->exec('INSERT INTO sites VALUES (2), (3)');
    $pdo->exec("INSERT INTO blog_posts VALUES
        (1, 2, 'jak-vybrat-misto-na-foceni', NULL), (2, 2, 'already-cleared', '[]'), (3, 3, 'other-site', NULL)");
    $pdo->exec("INSERT INTO portfolio_entries VALUES (1, 2, 'kamila-a-matej', 'photo', NULL)");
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
} finally {
    $pdo->exec("DROP DATABASE `$name`");
}
