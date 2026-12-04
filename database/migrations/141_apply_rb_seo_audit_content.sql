-- Keep the source video in the CMS when a work is presented publicly as an article.
SET @portfolio_intro_sql := IF(
  EXISTS(SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'portfolio_entries' AND column_name = 'is_intro_article'),
  'SELECT 1',
  'ALTER TABLE portfolio_entries ADD COLUMN is_intro_article TINYINT UNSIGNED NOT NULL DEFAULT 0'
);
PREPARE portfolio_intro_stmt FROM @portfolio_intro_sql;
EXECUTE portfolio_intro_stmt;
DEALLOCATE PREPARE portfolio_intro_stmt;

-- RB keeps client content in the database. Scope it to the RB website.
UPDATE portfolio_entries pe
JOIN sites s ON s.id = pe.site_id
SET pe.is_intro_article = 1,
    pe.meta_title = 'Podzimní svatba v Jívové – Natálie a David | RB Videos & Photos',
    pe.meta_description = 'Příběh podzimní svatby Natálie a Davida v Jívové u Olomouce, od obřadu a proslovů po vzkazy rodiny a přátel.'
WHERE pe.slug = 'svatba-jivova-natalie-david'
  AND pe.is_intro_article = 0
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz');

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'service_package_id', 'text', 'Balíček z ceníku', 'foto-video-komplet', 20, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
WHERE TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
ON DUPLICATE KEY UPDATE page_id = VALUES(page_id);

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'registered_office', 'textarea', 'Sídlo podle registru (IČO, jméno a adresa)', CONCAT('29719194', CHAR(10), 'Tomáš Šincl', CHAR(10), 'Javoříčská 397/14, 784 01 Litovel'), 21, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
WHERE TRIM(BOTH '/' FROM p.url_path) = 'kontakt'
  AND s.company_registration_id = '29719194'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
ON DUPLICATE KEY UPDATE page_id = VALUES(page_id);
