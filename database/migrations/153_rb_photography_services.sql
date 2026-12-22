-- Reserve the original URL for the service, preserving the article ID and its gallery.
START TRANSACTION;
UPDATE blog_posts b
JOIN sites s ON s.id = b.site_id
LEFT JOIN blog_posts occupied ON occupied.site_id = s.id AND occupied.slug = 'jak-probiha-svatebni-foceni-v-olomouci'
LEFT JOIN pages p ON p.site_id = s.id AND TRIM(BOTH '/' FROM p.url_path) IN ('svatebni-fotograf-olomouc','jak-probiha-svatebni-foceni-v-olomouci')
LEFT JOIN portfolio_entries v ON v.site_id = s.id AND v.slug IN ('svatebni-fotograf-olomouc','jak-probiha-svatebni-foceni-v-olomouci')
SET b.slug = 'jak-probiha-svatebni-foceni-v-olomouci'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND b.slug = 'svatebni-fotograf-olomouc' AND b.status = 'published'
  AND occupied.id IS NULL AND p.id IS NULL AND v.id IS NULL
  AND EXISTS (SELECT 1 FROM portfolio_entries sample WHERE sample.site_id = s.id
    AND sample.slug = 'svatba-priprava-a-detail' AND sample.status = 'published');

INSERT INTO templates (site_id, name, html_source)
SELECT s.id, 'RB fotografické služby',
'<header class="hero svc-hero"><div class="container"><h1 data-block="hero_heading"></h1>
<p data-block="hero_sub"></p><div class="svc-actions" data-block="actions"></div></div></header>
<section class="section"><div class="container svc-detail" data-block="body"></div></section>'
FROM sites s WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND NOT EXISTS (SELECT 1 FROM templates t WHERE t.site_id = s.id AND t.name = 'RB fotografické služby');

INSERT INTO pages (site_id, template_id, title, slug, url_path, language, status, published_at)
SELECT s.id, t.id, service.title, service.slug, service.slug, 'cs', 'published', NOW()
FROM sites s
JOIN templates t ON t.site_id = s.id AND t.name = 'RB fotografické služby'
CROSS JOIN (
  SELECT 'svatebni-fotograf-olomouc' AS slug, 'Svatební fotograf v Olomouci' AS title, 'svatba-priprava-a-detail' AS sample
  UNION ALL SELECT 'tehotenske-foceni-olomouc', 'Těhotenské focení v Olomouci', 'tehotenske-ocekavani'
  UNION ALL SELECT 'boudoir-foceni-olomouc', 'Boudoir focení v Olomouci', 'modelka-boudoir-interier'
) service
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND (service.slug <> 'svatebni-fotograf-olomouc' OR EXISTS (
    SELECT 1 FROM blog_posts b WHERE b.site_id = s.id AND b.slug = 'jak-probiha-svatebni-foceni-v-olomouci' AND b.status = 'published'))
  AND EXISTS (SELECT 1 FROM portfolio_entries v WHERE v.site_id = s.id AND v.slug = service.sample AND v.status = 'published')
  AND NOT EXISTS (SELECT 1 FROM pages p WHERE p.site_id = s.id AND (p.slug = service.slug OR TRIM(BOTH '/' FROM p.url_path) = service.slug))
  AND NOT EXISTS (SELECT 1 FROM blog_posts b WHERE b.site_id = s.id AND b.slug = service.slug)
  AND NOT EXISTS (SELECT 1 FROM portfolio_entries v WHERE v.site_id = s.id AND v.slug = service.slug);

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, copy.k, copy.kind, copy.label, copy.val, copy.pos, 1
FROM pages p
JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB fotografické služby'
JOIN (
  SELECT 'svatebni-fotograf-olomouc' AS slug, 'hero_sub' AS k, 'textarea' AS kind, 'Úvod' AS label, 2 AS pos,
    'Od příprav a prvního pohledu až po večerní tanec. Zdeněk Černohlávek vám v Olomouci a okolí nafotí samotný obřad s portréty nebo celý svatební den.' AS val
  UNION ALL SELECT 'svatebni-fotograf-olomouc', 'actions', 'html', 'Odkazy', 3,
    '<a class="btn btn-primary" href="/kontakt?balicek=obrad-portrety#kontakt-form">Ověřit termín focení</a> <a class="btn btn-secondary" href="#ukazky">Prohlédnout fotografie</a>'
  UNION ALL SELECT 'svatebni-fotograf-olomouc', 'service_package_id', 'text', 'Balíček z ceníku', 4, 'obrad-portrety'
  UNION ALL SELECT 'svatebni-fotograf-olomouc', 'body', 'html', 'Nabídka a ukázky', 5,
    '<h2 id="ukazky">Jak mohou vypadat vaše fotografie</h2>
<p>Začněte u <a href="/svatba-priprava-a-detail">příprav ženicha a svatebních detailů</a>. Pro portréty si porovnejte <a href="/svatba-cihlova-zed">fotografie u cihlové zdi</a> s <a href="/svatba-obilne-pole">portréty v obilném poli</a>. Stačí nám poslat ukázku, která je vám blízká.</p>
<h2>Kolik času si na focení vyhradit?</h2>
<p>U malého obřadu se po gratulacích můžeme rovnou přesunout ke skupinkám a portrétům. Pokud chcete zachytit také přípravy a hostinu, vyberte si <a href="/kontakt?balicek=svatebni-foto-8h#kontakt-form">focení do osmi hodin</a>. Na večerní tanec i dění kolem něj se hodí <a href="/kontakt?balicek=svatebni-foto-cely-den#kontakt-form">celodenní reportáž</a>.</p>
<p>Předem spolu projdeme místa obřadu a oslavy. Na Svatém Kopečku jsme fotili <a href="/svatba-penzion-fojtstvi-nikola-jirka">svatbu Nikoly a Jirky v Penzionu Fojtství</a>. Když se celý den odehrává v jednom areálu, můžeme odejít na portréty jen na chvíli a vrátit se mezi hosty.</p>
<h2>Co dostanete po svatbě</h2>
<p>Fotografie vybereme, upravíme a předáme v online galerii. Rozsah a termín předání si domluvíme předem. Přečtěte si <a href="/jak-probiha-svatebni-foceni-v-olomouci">průvodce svatebním focením</a> a <a href="/hodnoceni">zkušenosti novomanželů</a>.</p>
<p>Chcete si uchovat i hlasy a proslovy? Podívejte se na <a href="/svatebni-kameraman-olomouc">filmy našeho kameramana</a> a <a href="/svatebni-foto-video">společný balíček fotografie a videa</a>.</p>
<p><a href="/kontakt#kontakt-form">Poslat datum a místo svatby</a></p>'
  UNION ALL SELECT 'tehotenske-foceni-olomouc', 'hero_sub', 'textarea', 'Úvod', 2,
    'Čekáte miminko a chcete pár klidných portrétů ve dvou nebo i se staršími dětmi? V Olomouci a okolí spolu vybereme místo, kam se vám bude dobře chodit.'
  UNION ALL SELECT 'tehotenske-foceni-olomouc', 'actions', 'html', 'Odkazy', 3,
    '<a class="btn btn-primary" href="/kontakt?balicek=portret-rodina#kontakt-form">Domluvit focení</a> <a class="btn btn-secondary" href="/tehotenske-ocekavani">Ukázka z přírody</a>'
  UNION ALL SELECT 'tehotenske-foceni-olomouc', 'service_package_id', 'text', 'Balíček z ceníku', 4, 'portret-rodina'
  UNION ALL SELECT 'tehotenske-foceni-olomouc', 'body', 'html', 'Nabídka a ukázky', 5,
    '<h2>V přírodě, nebo v ateliéru?</h2>
<p>Na <a href="/tehotenske-ocekavani">fotografiích páru při čekání na miminko</a> uvidíte, jak pracujeme s jemným světlem a drobnými gesty. Venku stačí krátká procházka a místo, kde se dá pohodlně zastavit. Pokud chcete soukromí a nezávislost na počasí, zvažte <a href="/kontakt?balicek=atelier#kontakt-form">focení v ateliéru</a>. Ceny obou variant najdete v <a href="/cenik">ceníku</a>.</p>
<h2>Co si vzít s sebou</h2>
<p>Vyberte si oblečení, ve kterém se dobře cítíte vsedě i ve stoje. Pro společné portréty pomůže sladit odstíny a vynechat velké nápisy. Pokud přijdou i děti, začneme společnými snímky a necháme jim prostor na hraní.</p>
<p>Napište nám, kdy se vám focení hodí, kolik vás přijde a jestli chcete fotit venku. Pro inspiraci přidáváme i <a href="/rodinne-a-portretni-foceni">rodinné focení s dětmi</a>.</p>'
  UNION ALL SELECT 'boudoir-foceni-olomouc', 'hero_sub', 'textarea', 'Úvod', 2,
    'Komorní portréty v přirozeném světle. Před focením si společně vybereme prostředí, oblečení i to, jak osobní mají výsledné snímky být.'
  UNION ALL SELECT 'boudoir-foceni-olomouc', 'actions', 'html', 'Odkazy', 3,
    '<a class="btn btn-primary" href="/kontakt#kontakt-form">Poptat boudoir focení</a> <a class="btn btn-secondary" href="/modelka-boudoir-interier">Prohlédnout portréty</a>'
  UNION ALL SELECT 'boudoir-foceni-olomouc', 'body', 'html', 'Nabídka a ukázky', 5,
    '<h2>Jak vybrat styl portrétů</h2>
<p>V <a href="/modelka-boudoir-interier">galerii boudoir fotografií</a> si všimněte rozdílu mezi měkkým světlem u okna a výrazným stínem. Vyberte si několik snímků, které se vám líbí. Pomohou nám domluvit se na náladě, prostředí i míře odhalení.</p>
<h2>Co si připravit</h2>
<p>Můžete začít v košili, svetru nebo šatech. Při focení vám poradíme, jak se natočit ke světlu a kam položit ruce. Předem spolu probereme také soukromí při focení a použití výsledných fotografií.</p>
<h2>Kolik focení stojí?</h2>
<p>Pro představu porovnejte <a href="/cenik">cenu portrétu a ateliérového focení</a>. U boudoir záleží také na zvoleném prostoru a rozsahu série. <a href="/kontakt#kontakt-form">Napište nám svou představu o focení v Olomouci</a> a domluvíme konkrétní nabídku.</p>
<p>Pro civilnější styl se podívejte na <a href="/rodinne-a-portretni-foceni">portrétní focení</a>.</p>'
) copy ON copy.slug = p.slug
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = copy.k
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND existing.id IS NULL;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'hero_heading', 'text', 'Nadpis', p.title, 1, 1
FROM pages p JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB fotografické služby'
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = 'hero_heading'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND existing.id IS NULL;

INSERT INTO seo_settings (page_id, meta_title, meta_description)
SELECT p.id, CONCAT(REPLACE(p.title, ' v Olomouci', ' Olomouc'), ' | RB Videos & Photos'), c.content
FROM pages p JOIN sites s ON s.id = p.site_id
JOIN templates t ON t.id = p.template_id AND t.name = 'RB fotografické služby'
JOIN content_blocks c ON c.page_id = p.id AND c.block_key = 'hero_sub'
LEFT JOIN seo_settings seo ON seo.page_id = p.id
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz') AND seo.id IS NULL;

UPDATE content_blocks c JOIN pages p ON p.id = c.page_id JOIN sites s ON s.id = p.site_id
JOIN pages photo ON photo.site_id = s.id AND photo.slug = 'svatebni-fotograf-olomouc' AND photo.status = 'published'
SET c.content = CONCAT(REPLACE(c.content, 'href="/svatebni-fotograf-olomouc">Jak probíhá', 'href="/jak-probiha-svatebni-foceni-v-olomouci">Jak probíhá'),
  '<h2>Ukázky svatebních filmů a fotografií</h2>
<p><a href="/svatba-marketa-a-petr-plaskovi">Přehrát film z hradu Šternberk</a> nebo <a href="/svatba-pavlina-a-marek-krylovi">svatbu Páji a Marka ve stodole Bešť</a>. K oběma filmům si můžete prohlédnout i snímky v příbězích <a href="/svatba-hrad-sternberk-marketa-petr">Markéty a Petra</a> a <a href="/svatba-hospudka-ve-stodole-best">Páji a Marka</a>.</p>
<p>Hledáte jen fotografie? Prohlédněte si <a href="/svatebni-fotograf-olomouc">nabídku svatebního fotografa v Olomouci</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = 'svatebni-foto-video' AND c.block_key = 'body'
  AND LOCATE('Ukázky svatebních filmů a fotografií', c.content) = 0;

UPDATE blog_posts b JOIN sites s ON s.id = b.site_id
JOIN pages p ON p.site_id = s.id AND p.slug = 'svatebni-fotograf-olomouc' AND p.status = 'published'
SET b.content = CONCAT(b.content, '<p><a href="/svatebni-fotograf-olomouc">Porovnat možnosti svatebního focení v Olomouci a ověřit termín</a></p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND b.slug = 'jak-probiha-svatebni-foceni-v-olomouci' AND LOCATE('/svatebni-fotograf-olomouc', b.content) = 0;
COMMIT;
