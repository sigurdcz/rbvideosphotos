-- Use the actual service photo on each installation. Keep editor-selected backgrounds.
INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'hero_bg', 'image', 'Hero foto', CONCAT('/', SUBSTRING(m.storage_path, 9)), 5, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
JOIN content_blocks b ON b.page_id = p.id AND b.block_key = 'body'
JOIN media m ON m.site_id = p.site_id AND m.width >= 1920
  AND m.storage_path = CONCAT('storage', SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, 'class="svc-detail__img" src="', -1), '"', 1))
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) IN ('svatebni-foto-video', 'rande-a-zasnuby', 'rodinne-a-portretni-foceni', 'reklamni-foto-video')
  AND LOCATE('class="svc-detail__img" src="/media/', b.content) > 0
ON DUPLICATE KEY UPDATE content = IF(COALESCE(TRIM(content_blocks.content), '') = '' OR content_blocks.content LIKE '%6ad28978%', VALUES(content), content_blocks.content);

UPDATE sites s
JOIN pages p ON p.site_id = s.id AND TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video'
JOIN content_blocks c ON c.page_id = p.id AND c.block_key = 'hero_bg'
JOIN media m ON m.site_id = s.id AND m.storage_path = CONCAT('storage', c.content) AND m.width >= 1920
SET s.default_hero_poster_url = c.content
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND s.default_hero_poster_url LIKE '%6ad28978%';

-- Drop only the known mobile downloads. Desktop and tablet keep their consent gate.
UPDATE sites s SET s.default_hero_video_url_mobile = NULL
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND SUBSTRING_INDEX(s.default_hero_video_url_mobile, '?', 1) REGEXP '/(vid_6adb5bb5f18490[.]66486969|vid_6ad924197c31e7[.]81797745)[.]mp4$'
  AND s.default_hero_poster_url <> '' AND s.default_hero_poster_url NOT LIKE '%6ad28978%';

UPDATE content_blocks c
JOIN pages p ON p.id = c.page_id
JOIN sites s ON s.id = p.site_id
SET c.content = ''
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = '' AND c.block_key = 'hero_video_mobile'
  AND SUBSTRING_INDEX(c.content, '?', 1) REGEXP '/(vid_6adb5bb5f18490[.]66486969|vid_6ad924197c31e7[.]81797745)[.]mp4$'
  AND s.default_hero_poster_url <> '' AND s.default_hero_poster_url NOT LIKE '%6ad28978%';

UPDATE content_blocks c
JOIN pages p ON p.id = c.page_id
JOIN sites s ON s.id = p.site_id
SET c.content = CONCAT('Fotíme a natáčíme v Olomouci, na Moravě i po celé České republice. ', c.content)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = 'cenik' AND c.block_key IN ('hero_intro', 'hero_sub')
  AND c.content LIKE 'Přehledné balíčky%' AND c.content NOT LIKE '%Olomouc%';

UPDATE content_blocks c
JOIN pages p ON p.id = c.page_id
JOIN sites s ON s.id = p.site_id
JOIN pages prices ON prices.site_id = s.id AND TRIM(BOTH '/' FROM prices.url_path) = 'cenik'
JOIN content_blocks price ON price.page_id = prices.id AND price.block_key = 'cenik_card_5_price'
JOIN content_blocks title ON title.page_id = prices.id AND title.block_key = 'cenik_card_5_title'
SET c.content = REPLACE(c.content, 'Každý okamžik si zaslouží být nezapomenutelný.', CONCAT('Svatební focení od ', TRIM(price.content), '.'))
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = '' AND c.block_key = 'hero_sub'
  AND title.content = 'Focení obřadu a portrétů' AND price.content LIKE '%Kč'
  AND c.content LIKE '%Každý okamžik si zaslouží být nezapomenutelný.%';

-- Pairs verified against the YouTube IDs on both public pages.
UPDATE blog_posts b
JOIN sites s ON s.id = b.site_id
JOIN (
  SELECT 'svatba-ruzove-udoli-ivanka-lubomir' AS article, 'svatba-ivanka-a-lubomir-neverilovi' AS film, 'L-zaa5hj-aU' AS video_id
  UNION ALL SELECT 'svatba-hospudka-ve-stodole-best' AS article, 'svatba-pavlina-a-marek-krylovi' AS film, '5ZlVVcIu10U' AS video_id
  UNION ALL SELECT 'zarijova-svatba-jivova-simona-michal' AS article, 'svatba-simona-a-michal-novakovi' AS film, 'cXU7Ty-kjyA' AS video_id
  UNION ALL SELECT 'svatba-u-robinsona-martina-jaroslav' AS article, 'svatba-martina-a-jaroslav-zackovi' AS film, 'b9WhNN8VYhc' AS video_id
  UNION ALL SELECT 'svatba-jivova-lucie-miroslav' AS article, 'svatba-lucie-a-miroslav-provazovi' AS film, 'hYj2w3P5rK8' AS video_id
  UNION ALL SELECT 'svatba-la-futerra-zlamanka-iveta-rene' AS article, 'svatba-iveta-a-rene-gruntovi' AS film, 'o-1xGllIShY' AS video_id
  UNION ALL SELECT 'svatba-rybnik-sobacov-michaela-jan' AS article, 'svatba-michaela-a-jan-junglingovi' AS film, '1z-qckQn5UU' AS video_id
  UNION ALL SELECT 'svatba-troubelice-marie-miroslav' AS article, 'svatba-marie-a-miroslav-video' AS film, 'O5i9TzCms5c' AS video_id
  UNION ALL SELECT 'podzimni-svatba-u-robinsona-ester-tomas' AS article, 'svatba-ester-a-tomas-krupovi' AS film, 'su0hKnBnCKw' AS video_id
  UNION ALL SELECT 'svatba-hrad-sternberk-marketa-petr' AS article, 'svatba-marketa-a-petr-plaskovi' AS film, 'DBWKJ46eM4c' AS video_id
  UNION ALL SELECT 'svatba-penzion-fojtstvi-nikola-jirka' AS article, 'svatba-nikola-a-jirka-kankovsti' AS film, 'C1wL3QFZhn0' AS video_id
  UNION ALL SELECT 'svatba-arboretum-bila-lhota-helena-tomas' AS article, 'svatba-tomas-a-helena-hufovi' AS film, 'GBKJ_VB_Nmw' AS video_id
) links ON links.article = b.slug
JOIN portfolio_entries v ON v.site_id = b.site_id AND v.slug = links.film
SET b.content = CONCAT(b.content,
    IF(LOCATE(CONCAT('href="/', v.slug, '"'), b.content) = 0, CONCAT('<p><a href="/', v.slug, '">Přehrát svatební film</a></p>'), ''),
    IF(LOCATE('href="/cenik', b.content) = 0, '<p><a href="/cenik">Ceník svatebního focení a videa</a></p>', '')),
    v.description = IF(LOCATE(CONCAT('href="/', b.slug, '"'), COALESCE(v.description, '')) = 0,
        CONCAT(COALESCE(v.description, ''), '<p><a href="/', b.slug, '">Přečíst si příběh svatby</a></p>'), v.description)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND b.status = 'published' AND v.status = 'published'
  AND LOCATE(links.video_id, b.content) > 0 AND LOCATE(links.video_id, v.video_url) > 0;
