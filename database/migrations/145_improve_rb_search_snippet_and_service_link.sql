-- Keep RB copy in the CMS and update only the two affected routes.
UPDATE seo_settings seo
JOIN pages p ON p.id = seo.page_id
JOIN sites s ON s.id = p.site_id
SET seo.meta_description = 'Svatební fotograf a kameraman z Olomouce. Prohlédněte si celé svatební galerie, ukázky filmů a ceny focení i videa.'
WHERE TRIM(BOTH '/' FROM p.url_path) = ''
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND seo.meta_description = 'Svatební fotografie a video v Olomouci a po celé ČR. Přirozené záběry, filmové video a profesionální přístup pro váš den.';

UPDATE content_blocks cb
JOIN pages p ON p.id = cb.page_id
JOIN sites s ON s.id = p.site_id
SET cb.content = REPLACE(cb.content, '<h2>Co dostanete</h2>',
  '<p>Co si připravit předem a co vás čeká v den svatby, popisujeme v článku <a href="/svatebni-fotograf-olomouc">Jak probíhá svatební focení v Olomouci</a>.</p><h2>Co dostanete</h2>')
WHERE TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND cb.block_key = 'body'
  AND LOCATE('<h2>Co dostanete</h2>', cb.content) > 0
  AND LOCATE('/svatebni-fotograf-olomouc', cb.content) = 0;
