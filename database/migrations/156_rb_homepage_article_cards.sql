-- Cached homepage cards predate the change of article URLs in migrations 153 and 154.
UPDATE content_blocks c JOIN pages p ON p.id = c.page_id JOIN sites s ON s.id = p.site_id
JOIN blog_posts guide ON guide.site_id = s.id AND guide.slug = 'jak-probiha-svatebni-foceni-v-olomouci' AND guide.status = 'published'
JOIN pages family ON family.site_id = s.id AND TRIM(BOTH '/' FROM family.url_path) = 'rodinne-a-portretni-foceni' AND family.status = 'published'
SET c.content = REPLACE(REPLACE(REPLACE(c.content,
  'href="/svatebni-fotograf-olomouc"', 'href="/jak-probiha-svatebni-foceni-v-olomouci"'),
  'href="/rodinne-foceni-olomouc"', 'href="/rodinne-a-portretni-foceni"'),
  'alt=""', CASE
    WHEN c.content LIKE '%/reklamni-foto-video-pro-firmy%' THEN 'alt="Ukázka reklamního focení pro firmy"'
    WHEN c.content LIKE '%/rodinne-foceni-olomouc%' THEN 'alt="Rodinné focení s dítětem na louce"'
    WHEN c.content LIKE '%/svatebni-fotograf-olomouc%' THEN 'alt="Polibek novomanželů u kamenné zdi"'
    ELSE 'alt=""' END)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = '' AND c.block_key IN ('blog_1','blog_2','blog_3');

UPDATE seo_settings seo JOIN pages p ON p.id = seo.page_id JOIN sites s ON s.id = p.site_id
JOIN pages home ON home.site_id = s.id AND TRIM(BOTH '/' FROM home.url_path) = ''
JOIN content_blocks team ON team.page_id = home.id AND team.block_key = 'jb-about-visual__media'
JOIN media m ON m.site_id = s.id AND m.storage_path = CONCAT('storage/media/', SUBSTRING_INDEX(team.content, '/media/', -1))
SET seo.og_image_id = m.id, seo.twitter_image_id = COALESCE(seo.twitter_image_id, m.id)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = 'o-nas' AND seo.og_image_id IS NULL;

-- A detail photo is suitable for the planning guide without implying the venue was in Brno.
UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
JOIN blog_posts locations ON locations.site_id = s.id AND locations.slug = 'jak-vybrat-misto-na-foceni'
JOIN media m ON m.site_id = s.id AND m.original_filename = 'snubni-prsteny-listy-zapad-slunce-detail.webp'
SET b.featured_image_id = m.id
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND b.slug = 'svatebni-fotograf-brno' AND b.featured_image_id = locations.featured_image_id
  AND b.title = 'Svatební focení v Brně: jak naplánovat přesuny a portréty';

UPDATE templates t JOIN sites s ON s.id = t.site_id
SET t.html_source = REPLACE(t.html_source, 'class="hero svc-hero"', 'class="hero svc-hero svc-hero--photo"')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND t.name = 'RB fotografické služby';
