-- CMS service page. Keep existing pages, drafts and editorial overrides intact.
INSERT INTO templates (site_id, name, html_source)
SELECT s.id, 'RB – detail video služby',
'<header class="hero svc-hero"><div class="container">
<h1 data-block="hero_heading"></h1><p data-block="hero_sub"></p>
<div class="svc-actions" data-block="actions"></div></div></header>
<section class="section"><div class="container svc-detail" data-block="body"></div></section>'
FROM sites s
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND NOT EXISTS (SELECT 1 FROM templates t WHERE t.site_id = s.id AND t.name = 'RB – detail video služby')
  AND NOT EXISTS (SELECT 1 FROM pages p WHERE p.site_id = s.id AND p.slug = 'svatebni-kameraman-olomouc');

INSERT INTO pages (site_id, template_id, title, slug, url_path, language, status, published_at)
SELECT s.id, MIN(t.id), 'Svatební kameraman Olomouc', 'svatebni-kameraman-olomouc', 'svatebni-kameraman-olomouc', 'cs', 'published', NOW()
FROM sites s
JOIN templates t ON t.site_id = s.id AND t.name = 'RB – detail video služby'
LEFT JOIN pages p ON p.site_id = s.id AND (p.slug = 'svatebni-kameraman-olomouc' OR TRIM(BOTH '/' FROM p.url_path) = 'svatebni-kameraman-olomouc')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.id IS NULL
  AND NOT EXISTS (SELECT 1 FROM blog_posts b WHERE b.site_id = s.id AND b.slug = 'svatebni-kameraman-olomouc')
  AND NOT EXISTS (SELECT 1 FROM portfolio_entries v WHERE v.site_id = s.id AND v.slug = 'svatebni-kameraman-olomouc')
GROUP BY s.id;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, blocks.k, blocks.kind, blocks.label, blocks.copy_text, blocks.pos, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB – detail video služby'
CROSS JOIN (
  SELECT 'hero_heading' AS k, 'text' AS kind, 'Nadpis' AS label, 'Svatební kameraman v Olomouci' AS copy_text, 1 AS pos
  UNION ALL SELECT 'hero_sub', 'textarea', 'Úvod', 'Natočíme celý váš svatební den a sestříháme z něj film, ve kterém uslyšíte sliby, proslovy i smích hostů. Celodenní svatební video stojí 17 000 Kč.', 2
  UNION ALL SELECT 'actions', 'html', 'Odkazy', '<a class="btn btn-primary" href="/kontakt?balicek=svatebni-video-jen-natoceni#kontakt-form">Ověřit volný termín</a> <a class="btn btn-secondary" href="#filmy">Ukázky filmů</a>', 3
  UNION ALL SELECT 'body', 'html', 'Ukázky a nabídka', '<h2 id="filmy">Filmy ze skutečných svateb</h2>
<p>Podívejte se, jak vypadal obřad na hradě nebo oslava pod širým nebem. U každého filmu najdete i příběh svatby.</p>
<ul>
<li><a href="/svatba-nikola-a-jirka-kankovsti">Nikola a Jirka v Penzionu Fojtství</a> na Svatém Kopečku v Olomouci</li>
<li><a href="/svatba-marketa-a-petr-plaskovi">Markéta a Petr na hradě Šternberk</a> s oslavou v Pasece</li>
<li><a href="/svatba-martina-a-jaroslav-zackovi">Martina a Jaroslav U Robinsona</a> v Hradečné u Bílé Lhoty</li>
<li><a href="/svatba-ivanka-a-lubomir-neverilovi">Ivanka a Lubomír v Růžovém údolí</a> v Pivoníně u Zábřehu</li>
</ul>
<p><a href="/nase-prace#videogalerie">Další svatební filmy</a></p>
<h2>Jak natáčení probíhá</h2>
<p>Od ranních příprav po večerní zábavu necháváme den přirozeně plynout. Při portrétech vám poradíme, kam se postavit, aby vám slušelo světlo. Předem s vámi probereme ozvučení obřadu, živou hudbu a proslovy, aby ve filmu dobře zazněly i tiché okamžiky.</p>
<p>Natáčí a stříhá Tomáš Šincl. Když si objednáte i fotografie, přidá se Zdeněk Černohlávek. <a href="/o-nas">Poznejte náš tým</a> nebo si přečtěte <a href="/hodnoceni">hodnocení novomanželů</a>.</p>
<h2>Kolik stojí svatební video</h2>
<ul>
<li><a href="/kontakt?balicek=svatebni-video-jen-natoceni#kontakt-form">Jeden kameraman na celý den</a> za 17 000 Kč.</li>
<li><a href="/kontakt?balicek=svatebni-video-cely-den#kontakt-form">Dva kameramani</a> za 25 000 Kč zachytí ve stejnou chvíli vás i reakce hostů.</li>
<li><a href="/kontakt?balicek=foto-video-komplet#kontakt-form">Fotograf a kameraman</a> za 32 000 Kč sladí focení a natáčení do společného harmonogramu.</li>
</ul>
<p>Podrobnosti včetně dopravy najdete v <a href="/cenik">ceníku</a>. Prohlédněte si také <a href="/svatebni-foto-video">společnou nabídku fotografií a videa</a>.</p>
<h2>Jak dlouhý film dostaneme?</h2>
<p>Můžete si vybrat krátký sestřih na tři až pět minut nebo delší film s větší částí obřadu a proslovy. Rozsah i termín předání potvrdíme v nabídce ještě před svatbou.</p>
<h2>Natáčíte i mimo Olomouc?</h2>
<p>Ano, jezdíme po Moravě i celé republice. Podívejte se, jak probíhala <a href="/svatba-arboretum-bila-lhota-helena-tomas">svatba v arboretu Bílá Lhota</a> nebo <a href="/svatba-hospudka-ve-stodole-best">oslava ve stodole Bešť</a>.</p>
<p><a href="/kontakt?balicek=svatebni-video-jen-natoceni#kontakt-form">Ověřit dostupnost kameramana na váš termín</a></p>', 4
) blocks
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = blocks.k
WHERE p.slug = 'svatebni-kameraman-olomouc' AND existing.id IS NULL
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz');

INSERT INTO seo_settings (page_id, meta_title, meta_description)
SELECT p.id, 'Svatební kameraman Olomouc od 17 000 Kč | RB Videos & Photos',
  'Prohlédněte si svatební filmy z Olomouce a okolí. Celodenní natáčení s jedním nebo dvěma kameramany, samostatně i s focením. Ověřte si volný termín.'
FROM pages p
JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB – detail video služby'
LEFT JOIN seo_settings seo ON seo.page_id = p.id
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatebni-kameraman-olomouc' AND seo.id IS NULL;

UPDATE content_blocks b
JOIN pages p ON p.id = b.page_id
JOIN sites s ON s.id = p.site_id
JOIN pages film ON film.site_id = s.id AND film.slug = 'svatebni-kameraman-olomouc' AND film.status = 'published'
JOIN templates t ON t.id = film.template_id AND t.name = 'RB – detail video služby'
SET b.content = CONCAT(b.content, '<p>Chcete jen video? Podívejte se na ukázky a ceny služby <a href="/svatebni-kameraman-olomouc">svatební kameraman v Olomouci</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video' AND b.block_key = 'body'
  AND LOCATE('/svatebni-kameraman-olomouc', b.content) = 0;
