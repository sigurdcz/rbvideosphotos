START TRANSACTION;
-- Merge practical advice into the service. Retain the source article and media as a draft.
UPDATE content_blocks c JOIN pages p ON p.id = c.page_id JOIN sites s ON s.id = p.site_id
JOIN pages maternity ON maternity.site_id = s.id AND maternity.slug = 'tehotenske-foceni-olomouc' AND maternity.status = 'published'
JOIN pages portrait ON portrait.site_id = s.id AND portrait.slug = 'boudoir-foceni-olomouc' AND portrait.status = 'published'
SET c.content = CONCAT(REPLACE(c.content, 'href="/kontakt">nezávazné poptávky', 'href="/kontakt?balicek=portret-rodina#kontakt-form">nezávazné poptávky'),
  '<h2>Jak se připravit na rodinné focení v Olomouci</h2>
<p>S malými dětmi začínáme procházkou nebo hrou. Nechte jim čas, aby si na fotoaparát zvykly. Když se rozběhnou, chtějí se pochovat nebo potřebují pauzu, přizpůsobíme jim tempo. Podívejte se, jak vypadají <a href="/rodina-na-louce">fotografie rodiny na louce</a> a <a href="/rodina-levandulove-pole">rodinné portréty v levanduli</a>.</p>
<h3>Kam vyrazit a co si obléct</h3>
<p>V Olomouci vybereme park, klidné zákoutí ve městě nebo místo, kam chodíte spolu rádi. S kočárkem se hodí krátká cesta od parkování. Vezměte si pohodlné oblečení v několika sladěných barvách, dětem i něco na převlečení. Další tipy najdete v článku <a href="/jak-vybrat-misto-na-foceni">jak vybrat místo na focení</a>.</p>
<h3>Ateliér, těhotenské a osobní portréty</h3>
<p>Čekáte miminko? Projděte si <a href="/tehotenske-foceni-olomouc">těhotenské focení v Olomouci</a>. Pro představu o práci v interiéru se podívejte na <a href="/rodina-vanocni-studio">ukázku vánočního focení ve studiu</a> nebo na <a href="/boudoir-foceni-olomouc">komorní boudoir portréty</a>.</p>
<p>Hotové fotografie si stáhnete z online galerie a můžete ji sdílet s blízkými. <a href="/kontakt?balicek=portret-rodina#kontakt-form">Poptat rodinné focení</a> nebo <a href="/kontakt?balicek=atelier#kontakt-form">domluvit ateliér</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND TRIM(BOTH '/' FROM p.url_path) = 'rodinne-a-portretni-foceni'
  AND p.status = 'published' AND c.block_key = 'body' AND LOCATE('/rodina-levandulove-pole', c.content) = 0;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'service_package_id', 'text', 'Balíček z ceníku', 'portret-rodina', 8, 1
FROM pages p JOIN sites s ON s.id = p.site_id
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = 'service_package_id'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND TRIM(BOTH '/' FROM p.url_path) = 'rodinne-a-portretni-foceni' AND existing.id IS NULL;

INSERT INTO redirects (site_id, from_path, to_path, status_code)
SELECT s.id, '/rodinne-foceni-olomouc', '/rodinne-a-portretni-foceni', 301
FROM sites s JOIN pages p ON p.site_id = s.id AND p.status = 'published'
JOIN content_blocks c ON c.page_id = p.id AND c.block_key = 'body' AND LOCATE('/rodina-levandulove-pole', c.content) > 0
JOIN blog_posts b ON b.site_id = s.id AND b.slug = 'rodinne-foceni-olomouc' AND b.status = 'published'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND TRIM(BOTH '/' FROM p.url_path) = 'rodinne-a-portretni-foceni'
  AND NOT EXISTS (SELECT 1 FROM redirects r WHERE r.site_id = s.id AND r.from_path IN ('/rodinne-foceni-olomouc','/rodinne-a-portretni-foceni'));

UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
JOIN redirects r ON r.site_id = s.id AND r.from_path = '/rodinne-foceni-olomouc'
  AND r.to_path = '/rodinne-a-portretni-foceni' AND r.status_code = 301
SET b.status = 'draft'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND b.slug = 'rodinne-foceni-olomouc' AND b.status = 'published';

UPDATE content_blocks c JOIN pages p ON p.id = c.page_id JOIN sites s ON s.id = p.site_id
SET c.content = CONCAT(c.content, '<h2>Fotografie lidí a značek</h2><p>Pro týmovou stránku si prohlédněte <a href="/firemni-portret">ukázky firemních portrétů</a>. Pokud připravujete kampaň, přečtěte si, <a href="/reklamni-foto-video-pro-firmy">jak naplánovat reklamní focení a video pro firmu</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND TRIM(BOTH '/' FROM p.url_path) = 'reklamni-foto-video'
  AND c.block_key = 'body' AND LOCATE('/reklamni-foto-video-pro-firmy', c.content) = 0;

UPDATE seo_settings seo JOIN pages p ON p.id = seo.page_id JOIN sites s ON s.id = p.site_id
JOIN content_blocks price ON price.page_id = p.id AND price.block_key = 'cenik_card_7_price'
SET seo.meta_title = CONCAT('Ceník focení od ', TRIM(price.content), ' a svatebního videa | RB Videos & Photos')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND TRIM(BOTH '/' FROM p.url_path) = 'cenik'
  AND price.content LIKE '%Kč' AND seo.meta_title LIKE 'Ceník focení a svatebního videa%';

UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
SET b.meta_title = 'Svatba ve stodole Bešť, Zábeštní Lhota | Pája a Marek'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND b.slug = 'svatba-hospudka-ve-stodole-best'
  AND b.meta_title LIKE 'Svatba v Hospůdce ve stodole Bešť%';

-- Source text and media dates disagree. Do not infer the ceremony date from the upload.
UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
SET b.excerpt = REPLACE(b.excerpt, 'Zářijová svatba', 'Svatba'),
    b.meta_description = REPLACE(b.meta_description, 'Zářijová svatba', 'Svatba'),
    b.content = REPLACE(REPLACE(REPLACE(b.content,
      'oslavu 2. září 2025 U Robinsona', 'oslavu U Robinsona'),
      'Začátek září je pro venkovní svatbu často velmi příjemný: hlavní letní vedra mohou ustoupit, zeleň zůstává výrazná a slunce klesá dříve a odpolední světlo rychleji měkne.',
      'Když se celý den odehrává v jednom areálu, dá se čas na portréty přizpůsobit světlu i programu hostiny.'),
      'Začátek září ve fotografii a videu', 'Světlo při venkovním focení a natáčení')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND b.slug = 'svatba-u-robinsona-martina-jaroslav';

-- The demo database can lack the Brno article. Use a planning guide without inventing a client story.
INSERT INTO blog_posts (site_id, slug, title, status, published_at, featured_image_id)
SELECT s.id, 'svatebni-fotograf-brno', 'Jak probíhá svatební focení v Brně', 'published', NOW(), b.featured_image_id
FROM sites s JOIN blog_posts b ON b.site_id = s.id AND b.slug = 'jak-vybrat-misto-na-foceni'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND NOT EXISTS (SELECT 1 FROM blog_posts x WHERE x.site_id = s.id AND x.slug = 'svatebni-fotograf-brno')
  AND NOT EXISTS (SELECT 1 FROM pages x WHERE x.site_id = s.id AND TRIM(BOTH '/' FROM x.url_path) = 'svatebni-fotograf-brno')
  AND NOT EXISTS (SELECT 1 FROM portfolio_entries x WHERE x.site_id = s.id AND x.slug = 'svatebni-fotograf-brno');

UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
SET b.title = 'Svatební focení v Brně: jak naplánovat přesuny a portréty',
    b.meta_title = 'Svatební focení v Brně: centrum, nebo okolí hostiny?',
    b.excerpt = 'Jak si rozvrhnout portréty, když máte obřad v centru Brna a hostinu za městem? Ukážeme dvě varianty podle toho, kolik času chcete strávit s hosty.',
    b.meta_description = 'Dvě varianty svatebního focení v Brně. Kdy zůstat po obřadu v centru, kdy fotit u hostiny a jak si připravit plán pro déšť.',
    b.content = '<p>Než si vyberete místo na portréty, napište si čas konce obřadu a začátku oběda. Mezi ně se musí vejít gratulace, společná fotografie, cesta i pár minut na přivítání v restauraci. V centru Brna počítejte také s cestou pěšky od auta.</p>
<h2>Obřad v centru, portréty cestou</h2>
<p>Chcete mít na fotografiích ulice kolem Petrova nebo výhled z Denisových sadů? Zvolte jednu krátkou trasu od obřadu. Svědci mohou mezitím doprovodit hosty k autům. Předem si ověříme přístup, podmínky focení a místo, kde se zase potkáme s řidičem.</p>
<h2>Když se hostina koná za Brnem</h2>
<p>Pokud na přesun zbývá málo času, vyfoťte se po obřadu společně s hosty a odjeďte s nimi. Na portréty se dá odejít během volnější části odpoledne u místa oslavy. Při výběru zahrady nebo sadu se podívejte, kam v tu dobu dopadá slunce a kudy chodí obsluha.</p>
<h2>Co když bude pršet?</h2>
<p>Požádejte místo hostiny o fotku světlé místnosti s oknem nebo krytého dvora. Zjistěte, zda bude prostor během příprav sálu volný. Pro větší rodinné skupiny se hodí širší průchod, kam se pohodlně dostanou i prarodiče.</p>
<h2>Co nám poslat k nabídce</h2>
<p>Vyjíždíme z Olomouce. K datu přidejte adresy příprav, obřadu a hostiny, začátek oběda a informaci, jestli chcete fotit i večer. Podle trasy s vámi probereme dopravu a vhodný rozsah focení.</p>
<p><a href="/jak-vybrat-misto-na-foceni">Jak vybrat místo na focení</a> · <a href="/cenik">Porovnat svatební balíčky</a> · <a href="/kontakt#kontakt-form">Poptat focení v Brně</a></p>'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND b.slug = 'svatebni-fotograf-brno'
  AND b.title = 'Jak probíhá svatební focení v Brně' AND b.status = 'published';
COMMIT;
