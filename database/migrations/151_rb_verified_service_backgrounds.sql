-- Use verified originals. The two libraries use different paths for the same services.
INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'hero_bg', 'image', 'Hero foto', CONCAT('/', SUBSTRING(m.storage_path, 9)), 5, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
JOIN (
  SELECT 'svatebni-foto-video' AS service_path, 'storage/media/2026/10/img_6ad2c5cda46901.85183988.webp' AS photo
  UNION ALL SELECT 'rande-a-zasnuby' AS service_path, 'storage/media/2026/10/img_6ad2c5d01604f3.04263853.webp' AS photo
  UNION ALL SELECT 'rodinne-a-portretni-foceni' AS service_path, 'storage/media/2026/10/img_6ad2c5d154e467.77224421.webp' AS photo
  UNION ALL SELECT 'reklamni-foto-video' AS service_path, 'storage/media/2026/10/img_6ad2c674936462.02581391.webp' AS photo
  UNION ALL SELECT 'svatebni-foto-video' AS service_path, 'storage/media/2026/10/img_6ad23610488d61.05727659.webp' AS photo
  UNION ALL SELECT 'rande-a-zasnuby' AS service_path, 'storage/media/2026/10/img_6ad2365236aab7.45134741.webp' AS photo
  UNION ALL SELECT 'rodinne-a-portretni-foceni' AS service_path, 'storage/media/2026/10/img_6ad236533f8360.28548041.webp' AS photo
  UNION ALL SELECT 'reklamni-foto-video' AS service_path, 'storage/media/2026/10/img_6ad236542f6f00.21426902.webp' AS photo
) photos ON photos.service_path = TRIM(BOTH '/' FROM p.url_path)
JOIN media m ON m.site_id = p.site_id AND m.storage_path = photos.photo AND m.width >= 1920
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
ON DUPLICATE KEY UPDATE content = IF(
  COALESCE(TRIM(content_blocks.content), '') = ''
  OR content_blocks.content LIKE '%/img_6ad2c5d2%'
  OR content_blocks.content LIKE '%/img_6ad28978%',
  VALUES(content), content_blocks.content);

UPDATE sites s
JOIN pages p ON p.site_id = s.id AND TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video'
JOIN content_blocks c ON c.page_id = p.id AND c.block_key = 'hero_bg'
JOIN media m ON m.site_id = s.id AND m.storage_path = CONCAT('storage', c.content) AND m.width >= 1920
SET s.default_hero_poster_url = c.content
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND (s.default_hero_poster_url LIKE '%/img_6ad2c5d2%' OR s.default_hero_poster_url LIKE '%/img_6ad28978%');

-- If 148 could not resolve the old placeholder it retained the mobile video.
UPDATE sites s SET s.default_hero_video_url_mobile = NULL
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND SUBSTRING_INDEX(s.default_hero_video_url_mobile, '?', 1) REGEXP '/(vid_6adb5bb5f18490[.]66486969|vid_6ad924197c31e7[.]81797745)[.]mp4$'
  AND s.default_hero_poster_url <> '' AND s.default_hero_poster_url NOT LIKE '%6ad28978%';
