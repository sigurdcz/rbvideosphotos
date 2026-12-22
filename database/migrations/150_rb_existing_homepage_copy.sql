-- Earlier copy repairs covered blocks but left the label in stored template HTML.
UPDATE templates t
JOIN pages p ON p.template_id = t.id AND p.site_id = t.site_id
JOIN sites s ON s.id = p.site_id
SET t.html_source = REPLACE(t.html_source, '>Co o nas rikaji<', '>Co o nás říkají<')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = ''
  AND LOCATE(BINARY '>Co o nas rikaji<', t.html_source) > 0;

-- Only the alternate homepage introduction observed on staging.
UPDATE content_blocks c
JOIN pages p ON p.id = c.page_id
JOIN sites s ON s.id = p.site_id
JOIN pages prices ON prices.site_id = s.id AND TRIM(BOTH '/' FROM prices.url_path) = 'cenik'
JOIN content_blocks price ON price.page_id = prices.id AND price.block_key = 'cenik_card_5_price'
JOIN content_blocks title ON title.page_id = prices.id AND title.block_key = 'cenik_card_5_title'
SET c.content = CONCAT('Svatební focení od ', TRIM(price.content), '. Fotíme a natáčíme v Olomouci i po celé České republice.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = '' AND c.block_key = 'hero_sub'
  AND title.content = 'Focení obřadu a portrétů' AND price.content LIKE '%Kč'
  AND c.content = 'Zachytíme váš příběh navždy. Profesionální svatební fotografie a video v Olomouci a po celé České republice.';
