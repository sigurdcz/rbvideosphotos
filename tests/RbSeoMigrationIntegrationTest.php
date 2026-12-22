<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
App\Core\Env::load(dirname(__DIR__) . '/.env');
if ($_ENV['DB_HOST'] !== '127.0.0.1' || $_ENV['DB_NAME'] !== 'test') {
    throw new RuntimeException('Requires local test database.');
}
$db = new PDO('mysql:host=127.0.0.1;dbname=test;charset=utf8mb4', $_ENV['DB_USER'], $_ENV['DB_PASS'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
foreach (['sites', 'media', 'pages', 'content_blocks', 'blog_posts', 'portfolio_entries', 'templates', 'seo_settings', 'redirects', 'blog_media', 'portfolio_media'] as $table) {
    if (!preg_match("~CREATE TABLE IF NOT EXISTS `$table` (.*?)[)] ENGINE=~s", $schema, $match)) {
        throw new RuntimeException("Missing schema for $table");
    }
    // Temporary tables cannot have foreign keys.
    $definition = preg_replace('/,\s*CONSTRAINT .*/s', '', $match[1]);
    $db->exec("CREATE TEMPORARY TABLE $table $definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$db->exec("INSERT INTO sites (id,name,domain,default_hero_poster_url,default_hero_video_url_mobile)
    VALUES (1,'RB','https://rbvideosphotos.cz','/media/img_6ad2897814d940.30216091_md.webp','/media/vid_6adb5bb5f18490.66486969.mp4')");
$db->exec("INSERT INTO pages (id,site_id,title,slug,url_path) VALUES
    (1,1,'Wedding','svatebni-foto-video','/svatebni-foto-video'),(2,1,'Home','home','/'),(3,1,'Prices','cenik','/cenik')");
$db->exec("INSERT INTO media (site_id,original_filename,storage_path,width,height,mime_type)
    VALUES (1,'photo.webp','storage/media/photo.webp',1920,1280,'image/webp')");
$db->exec(<<<'SQL'
INSERT INTO content_blocks (page_id,block_key,content) VALUES
(1,'body','<img class="svc-detail__img" src="/media/photo.webp">'),
(2,'hero_sub','Každý okamžik si zaslouží být nezapomenutelný.'),
(3,'hero_intro','Přehledné balíčky pro svatby.'),
(3,'cenik_card_5_title','Focení obřadu a portrétů'),(3,'cenik_card_5_price','7 000 Kč')
SQL);
$db->exec("INSERT INTO blog_posts (site_id,title,slug,status,content)
    VALUES (1,'A','svatba-hospudka-ve-stodole-best','published','https://www.youtube.com/watch?v=5ZlVVcIu10U')");
$db->exec("INSERT INTO portfolio_entries (site_id,title,slug,status,video_url)
    VALUES (1,'B','svatba-pavlina-a-marek-krylovi','published','https://youtu.be/5ZlVVcIu10U')");
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/148_rb_service_photos_and_wedding_links.sql');
for ($i = 0; $i < 2; $i++) {
    $db->exec($sql);
    foreach ([
        'SELECT default_hero_poster_url FROM sites' => '/media/photo.webp',
        'SELECT default_hero_video_url_mobile FROM sites' => null,
        "SELECT content FROM content_blocks WHERE block_key='hero_sub'" => 'Svatební focení od 7 000 Kč.',
        "SELECT content FROM content_blocks WHERE block_key='hero_intro'" => 'Fotíme a natáčíme v Olomouci, na Moravě i po celé České republice. Přehledné balíčky pro svatby.',
    ] as $query => $expected) {
        if ($db->query($query)->fetchColumn() !== $expected) throw new RuntimeException($query);
    }
    $article = $db->query('SELECT content FROM blog_posts')->fetchColumn();
    $film = $db->query('SELECT description FROM portfolio_entries')->fetchColumn();
    if (substr_count($article, '/svatba-pavlina') !== 1 || substr_count($article, '/cenik') !== 1
        || substr_count($film, '/svatba-hospudka') !== 1) throw new RuntimeException('Incorrect links');
}
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/149_rb_wedding_videographer.sql');
for ($i = 0; $i < 2; $i++) {
    $db->exec($sql);
    $page = $db->query("SELECT p.id FROM pages p JOIN seo_settings seo ON seo.page_id=p.id
        WHERE p.slug = 'svatebni-kameraman-olomouc' AND p.status='published'")->fetchAll(PDO::FETCH_COLUMN);
    if (count($page) !== 1 || (int)$db->query('SELECT COUNT(*) FROM content_blocks WHERE page_id=' . (int)$page[0])->fetchColumn() !== 4
        || substr_count($db->query("SELECT content FROM content_blocks WHERE page_id=1 AND block_key='body'")->fetchColumn(), '/svatebni-kameraman-olomouc') !== 1) {
        throw new RuntimeException('Unexpected videographer page, metadata or links');
    }
}
$html = (new App\Services\PageRenderer())->render(
    $db->query('SELECT html_source FROM templates')->fetchColumn(),
    $db->query('SELECT * FROM content_blocks WHERE page_id=' . (int)$page[0])->fetchAll(PDO::FETCH_ASSOC),
    []
);
if (substr_count($html, '<h1') !== 1 || !str_contains($html, 'kameraman v Olomouci')
    || !str_contains($html, 'href="/svatba-nikola-a-jirka-kankovsti"')
    || !str_contains($html, 'href="/kontakt?balicek=svatebni-video-jen-natoceni#kontakt-form"')) {
    throw new RuntimeException('Missing videographer content or links after CMS rendering');
}
$db->exec("INSERT INTO templates (id,site_id,name,html_source) VALUES (10,1,'Home','<p>Co o nas rikaji</p>')");
$db->exec("UPDATE pages SET template_id=10 WHERE id=2");
$db->exec("UPDATE content_blocks SET content='Zachytíme váš příběh navždy. Profesionální svatební fotografie a video v Olomouci a po celé České republice.' WHERE page_id=2");
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/150_rb_existing_homepage_copy.sql');
for ($i = 0; $i < 2; $i++) {
    $db->exec($sql);
    if ($db->query('SELECT html_source FROM templates WHERE id=10')->fetchColumn() !== '<p>Co o nás říkají</p>'
        || substr_count($db->query('SELECT content FROM content_blocks WHERE page_id=2')->fetchColumn(), '7 000 Kč') !== 1) {
        throw new RuntimeException('Unexpected homepage label or price');
    }
}
$photo = '/media/2026/10/img_6ad2c5cda46901.85183988.webp';
$db->exec("UPDATE media SET storage_path='storage$photo'");
$db->exec("UPDATE sites SET default_hero_poster_url='/media/img_6ad2c5d2095bd1.48576254.png'");
$db->exec("UPDATE content_blocks SET content='/media/img_6ad2c5d2095bd1.48576254.png' WHERE block_key='hero_bg'");
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/151_rb_verified_service_backgrounds.sql');
for ($i = 0; $i < 2; $i++) {
    $db->exec($sql);
    if ($db->query('SELECT default_hero_poster_url FROM sites')->fetchColumn() !== $photo
        || $db->query("SELECT content FROM content_blocks WHERE block_key='hero_bg'")->fetchColumn() !== $photo) {
        throw new RuntimeException('Unexpected service background or homepage poster');
    }
}
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/152_rb_video_service_story_links.sql');
for ($i = 0; $i < 2; $i++) {
    $db->exec($sql);
    $html = (new App\Services\PageRenderer())->render(
        $db->query("SELECT html_source FROM templates WHERE name='RB – detail video služby'")->fetchColumn(),
        $db->query('SELECT * FROM content_blocks WHERE page_id=' . (int)$page[0])->fetchAll(PDO::FETCH_ASSOC),
        []
    );
    $doc = new DOMDocument();
    $doc->loadHTML($html, LIBXML_NOERROR);
    $xpath = new DOMXPath($doc);
    foreach ([
        'svatba-penzion-fojtstvi-nikola-jirka' => 'svatba-nikola-a-jirka-kankovsti',
        'svatba-hrad-sternberk-marketa-petr' => 'svatba-marketa-a-petr-plaskovi',
        'svatba-u-robinsona-martina-jaroslav' => 'svatba-martina-a-jaroslav-zackovi',
        'svatba-ruzove-udoli-ivanka-lubomir' => 'svatba-ivanka-a-lubomir-neverilovi',
        'svatba-arboretum-bila-lhota-helena-tomas' => 'svatba-tomas-a-helena-hufovi',
        'svatba-hospudka-ve-stodole-best' => 'svatba-pavlina-a-marek-krylovi',
    ] as $story => $film) {
        if ($xpath->query("//li[a[@href='/$story'] and a[@href='/$film']]")->length !== 1) {
            throw new RuntimeException("Missing or repeated wedding links for $story");
        }
    }
    if (substr_count($html, 'href="/proc-mit-svatebni-video"') !== 1 || !str_contains($html, 'href="/hodnoceni"')) {
        throw new RuntimeException('Missing guide or reviews');
    }
}
$db->exec(<<<'SQL'
INSERT INTO pages (id,site_id,title,slug,url_path,status) VALUES
(20,1,'Family','rodinne-a-portretni-foceni','rodinne-a-portretni-foceni','published');
INSERT INTO content_blocks (page_id,block_key,content) VALUES
(20,'body','<p>Family</p>'),(3,'cenik_card_7_price','2 000 Kč');
INSERT INTO seo_settings (page_id,meta_title) VALUES (3,'Ceník focení a svatebního videa');
INSERT INTO blog_posts (site_id,title,slug,status,content) VALUES
(1,'Photography','svatebni-fotograf-olomouc','published','<p>Guide</p>'),
(1,'Family','rodinne-foceni-olomouc','published','<p>Original</p>'),
(1,'Locations','jak-vybrat-misto-na-foceni','published','<p>Locations</p>');
INSERT INTO portfolio_entries (site_id,title,slug,status,hero_image_id) VALUES
(1,'Details','svatba-priprava-a-detail','published',1),
(1,'Field','svatba-obilne-pole','published',1),
(1,'Maternity','tehotenske-ocekavani','published',1),
(1,'Boudoir','modelka-boudoir-interier','published',1);
UPDATE media SET alt_text='Bešť - svatební fotografie RB Videos & Photos' WHERE id=1;
UPDATE blog_posts SET featured_image_id=1 WHERE slug='svatba-hospudka-ve-stodole-best';
SQL);
for ($i = 0; $i < 2; $i++) {
    foreach (['153_rb_photography_services','154_rb_family_and_editorial_links','155_rb_page_previews_and_photo_descriptions'] as $migration) {
        $db->exec(file_get_contents(dirname(__DIR__) . '/database/migrations/' . $migration . '.sql'));
    }
    foreach ([
        "SELECT COUNT(*) FROM pages WHERE slug='svatebni-fotograf-olomouc' AND status='published'" => 1,
        "SELECT COUNT(*) FROM blog_posts WHERE slug='jak-probiha-svatebni-foceni-v-olomouci' AND content LIKE '%Guide%'" => 1,
        "SELECT COUNT(*) FROM blog_posts WHERE slug='rodinne-foceni-olomouc' AND status='draft' AND content LIKE '%Original%'" => 1,
        "SELECT COUNT(*) FROM redirects WHERE from_path='/rodinne-foceni-olomouc' AND status_code=301 AND to_path='/rodinne-a-portretni-foceni'" => 1,
        "SELECT COUNT(*) FROM content_blocks WHERE block_key='service_package_id' AND content='portret-rodina'" => 2,
        "SELECT COUNT(*) FROM seo_settings WHERE meta_title LIKE '%2 000 Kč%'" => 1,
        "SELECT COUNT(*) FROM media WHERE alt_text LIKE '%hostině%'" => 1,
        "SELECT COUNT(*) FROM pages p JOIN seo_settings seo ON seo.page_id=p.id WHERE p.slug IN ('svatebni-fotograf-olomouc','tehotenske-foceni-olomouc','boudoir-foceni-olomouc') AND seo.og_image_id=1" => 3,
    ] as $query => $expected) {
        if ((int)$db->query($query)->fetchColumn() !== $expected) throw new RuntimeException($query);
    }
}
$view = App\View\ViewFactory::forTheme('golden-bash-diagonal');
$data = [
    'post' => ['title' => 'Wedding', 'date' => '', 'author' => '', 'excerpt' => '', 'image_url' => '',
        'content' => '<p>Intro</p><h2>First</h2><p>Story</p><h2>Second</h2><p>End</p>'],
    'gallery' => array_map(static fn($n) => ['full' => "/media/$n.webp", 'thumb' => "/media/t$n.webp",
        'alt' => "Photo $n", 'label' => "Photo $n"], [1,2]),
];
$article = $view->render('archetypes/blog-detail', $data);
if (substr_count($article, 'class="bg-item gb-story-photo"') !== 2
    || !preg_match('~Intro.*1.webp.*First.*2.webp.*Second~s', $article)) {
    throw new RuntimeException('Unexpected article photo positions');
}
$data['post']['content'] = '<section>' . $data['post']['content'] . '</section>';
if (!str_contains($view->render('archetypes/blog-detail', $data), 'class="bg-gallery"')) {
    throw new RuntimeException('Nested article content must stay intact');
}
$db->exec(<<<'SQL'
INSERT INTO content_blocks (page_id,block_key,content) VALUES
(2,'blog_2','<img alt=""><a href="/rodinne-foceni-olomouc">Family</a>'),
(2,'blog_3','<a href="/svatebni-fotograf-olomouc">Guide</a>')
SQL);
for ($i = 0; $i < 2; $i++) {
    $db->exec(file_get_contents(dirname(__DIR__) . '/database/migrations/156_rb_homepage_article_cards.sql'));
    $cards = $db->query("SELECT content FROM content_blocks WHERE page_id=2 AND block_key LIKE 'blog_%' ORDER BY block_key")->fetchAll(PDO::FETCH_COLUMN);
    if (!str_contains($cards[0], '/rodinne-a-portretni-foceni') || !str_contains($cards[1], '/jak-probiha-svatebni-foceni-v-olomouci')) {
        throw new RuntimeException('Stale article cards on homepage');
    }
}
echo "Migrations 148 to 156 passed twice. CMS render OK.\n";
