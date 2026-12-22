-- Match the two verified photographs by article and the original importer label.
UPDATE media m
JOIN sites s ON s.id = m.site_id
JOIN blog_posts b ON b.site_id = s.id
JOIN (
  SELECT 'svatba-ruzove-udoli-ivanka-lubomir' AS slug, 'Ivanka a Lubomír leží vedle sebe v trávě se svatební kyticí' AS first_alt, 'Novomanželé se drží za ruce ve vysoké trávě v Růžovém údolí' AS second_alt
  UNION ALL SELECT 'svatba-hospudka-ve-stodole-best' AS slug, 'Pája a Marek při svatební hostině v dřevěné stodole Bešť' AS first_alt, 'Pája a Marek pod průsvitným závojem na zahradě' AS second_alt
  UNION ALL SELECT 'zarijova-svatba-jivova-simona-michal' AS slug, 'Simona a Michal se procházejí mezi travinami v Jívové' AS first_alt, 'Michal se sklání k Simoně mezi dvěma řadami svatebních hostů' AS second_alt
  UNION ALL SELECT 'svatba-u-robinsona-martina-jaroslav' AS slug, 'Martina a Jaroslav se líbají pod zelenými větvemi U Robinsona' AS first_alt, 'Novomanželé pod světelným srdcem mezi hosty s prskavkami' AS second_alt
  UNION ALL SELECT 'svatba-jivova-lucie-miroslav' AS slug, 'Lucie a Miroslav u svatební brány s růžovou látkou v Jívové' AS first_alt, 'Miroslav a Lucie na dřevěné houpačce nad údolím' AS second_alt
  UNION ALL SELECT 'svatba-la-futerra-zlamanka-iveta-rene' AS slug, 'Iveta a René procházejí mezi svatebními hosty ve Zlámance' AS first_alt, 'Detail úsměvu ženicha při setkání s nevěstou' AS second_alt
  UNION ALL SELECT 'svatba-rybnik-sobacov-michaela-jan' AS slug, 'Michaela s kyticí a Jan po obřadu u Sobáčova' AS first_alt, 'Jan objímá Michaelu na trávníku před stromy' AS second_alt
  UNION ALL SELECT 'svatba-troubelice-marie-miroslav' AS slug, 'Marie a Miroslav v objetí pod korunami stromů v Troubelicích' AS first_alt, 'Novomanželé si připíjejí v podvečerním světle' AS second_alt
  UNION ALL SELECT 'podzimni-svatba-u-robinsona-ester-tomas' AS slug, 'Ester a Tomáš na lesní cestě s podzimním listím U Robinsona' AS first_alt, 'Ester a Tomáš se dotýkají čely v detailním portrétu' AS second_alt
  UNION ALL SELECT 'svatba-hrad-sternberk-marketa-petr' AS slug, 'Petr objímá Markétu v prosluněné vysoké trávě' AS first_alt, 'Markéta a Petr na poli při západu slunce' AS second_alt
  UNION ALL SELECT 'svatba-penzion-fojtstvi-nikola-jirka' AS slug, 'Nikola se svatební kyticí mezi stromy na Svatém Kopečku' AS first_alt, 'První tanec novomanželů pod světelnými řetězy u Fojtství' AS second_alt
  UNION ALL SELECT 'svatba-arboretum-bila-lhota-helena-tomas' AS slug, 'Helena a Tomáš na červeném mostku v arboretu Bílá Lhota' AS first_alt, 'Nevěsta a ženich se na sebe usmívají mezi stromy v arboretu' AS second_alt
) caption ON caption.slug = b.slug
LEFT JOIN blog_media bm ON bm.blog_post_id = b.id AND bm.media_id = m.id
SET m.alt_text = IF(b.featured_image_id = m.id, caption.first_alt, caption.second_alt)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ((m.id = b.featured_image_id AND m.alt_text LIKE '% - svatební fotografie RB Videos%')
    OR (bm.id IS NOT NULL AND m.alt_text LIKE '% - fotografie 2'));

-- Use each gallery's own image, not a file copied across installations.
UPDATE seo_settings seo
JOIN pages p ON p.id = seo.page_id
JOIN sites s ON s.id = p.site_id
JOIN (
  SELECT 'svatebni-fotograf-olomouc' AS page_path, 'svatba-obilne-pole' AS work_slug
  UNION ALL SELECT 'tehotenske-foceni-olomouc' AS page_path, 'tehotenske-ocekavani' AS work_slug
  UNION ALL SELECT 'boudoir-foceni-olomouc' AS page_path, 'modelka-boudoir-interier' AS work_slug
  UNION ALL SELECT 'svatebni-kameraman-olomouc' AS page_path, 'svatba-priprava-a-detail' AS work_slug
  UNION ALL SELECT 'cenik' AS page_path, 'svatba-cihlova-zed' AS work_slug
  UNION ALL SELECT 'sluzby' AS page_path, 'svatba-lesni-kour' AS work_slug
  UNION ALL SELECT 'blog' AS page_path, 'svatba-auta-doprovod' AS work_slug
  UNION ALL SELECT 'nase-prace' AS page_path, 'aneta-a-martin' AS work_slug
  UNION ALL SELECT 'hodnoceni' AS page_path, 'simona-a-michal' AS work_slug
  UNION ALL SELECT 'kontakt' AS page_path, 'lenka-a-lukas' AS work_slug
  UNION ALL SELECT 'faq' AS page_path, 'kamila-a-matej' AS work_slug
  UNION ALL SELECT '' AS page_path, 'marie-a-miroslav' AS work_slug
) choice ON choice.page_path = TRIM(BOTH '/' FROM p.url_path)
JOIN portfolio_entries v ON v.site_id = p.site_id AND v.slug = choice.work_slug AND v.status = 'published'
JOIN media m ON m.site_id = s.id AND m.id = COALESCE(v.hero_image_id, v.thumbnail_image_id,
  (SELECT pm.media_id FROM portfolio_media pm WHERE pm.portfolio_id = v.id ORDER BY pm.sort_order, pm.id LIMIT 1))
SET seo.og_image_id = m.id, seo.twitter_image_id = COALESCE(seo.twitter_image_id, m.id)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND seo.og_image_id IS NULL;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'hero_bg', 'image', 'Úvodní fotografie', CONCAT('/', SUBSTRING(m.storage_path, 9)), 0, 1
FROM pages p JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB fotografické služby'
JOIN seo_settings seo ON seo.page_id = p.id
JOIN media m ON m.site_id = s.id AND m.id = seo.og_image_id AND m.storage_path LIKE 'storage/media/%'
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = 'hero_bg'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND existing.id IS NULL;

UPDATE seo_settings seo
JOIN pages p ON p.id = seo.page_id JOIN sites s ON s.id = p.site_id
JOIN content_blocks c ON c.page_id = p.id AND c.block_key = 'hero_bg'
JOIN media m ON m.site_id = s.id AND m.storage_path = CONCAT('storage', c.content)
SET seo.og_image_id = m.id, seo.twitter_image_id = COALESCE(seo.twitter_image_id, m.id)
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND seo.og_image_id IS NULL
  AND TRIM(BOTH '/' FROM p.url_path) IN ('o-nas','svatebni-foto-video','rodinne-a-portretni-foceni','rande-a-zasnuby','reklamni-foto-video');
