-- The policy belongs to RB content. The shared views only link to its public path.
INSERT INTO templates (site_id, name, html_source)
SELECT s.id, 'Ochrana osobních údajů – poptávky',
  '<article class="contact-privacy-policy"><h1 data-block="heading"></h1><div data-block="body"></div></article>'
FROM sites s
LEFT JOIN templates existing ON existing.site_id = s.id AND existing.name = 'Ochrana osobních údajů – poptávky'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND existing.id IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM pages p WHERE p.site_id = s.id AND p.slug = 'ochrana-osobnich-udaju'
  );

INSERT INTO pages (site_id, template_id, title, slug, url_path, language, status, published_at)
SELECT s.id, MIN(t.id), 'Zásady ochrany osobních údajů', 'ochrana-osobnich-udaju', 'ochrana-osobnich-udaju', 'cs', 'published', NOW()
FROM sites s
JOIN templates t ON t.site_id = s.id AND t.name = 'Ochrana osobních údajů – poptávky'
LEFT JOIN pages existing ON existing.site_id = s.id AND existing.slug = 'ochrana-osobnich-udaju'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND existing.id IS NULL
GROUP BY s.id;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'heading', 'text', 'Nadpis', 'Zásady ochrany osobních údajů', 1, 1
FROM pages p
JOIN templates t ON t.id = p.template_id AND t.name = 'Ochrana osobních údajů – poptávky'
JOIN sites s ON s.id = p.site_id
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = 'heading'
WHERE p.slug = 'ochrana-osobnich-udaju'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND existing.id IS NULL;

INSERT INTO content_blocks (page_id, block_key, block_type, label, content, sort_order, autofill_disabled)
SELECT p.id, 'body', 'html', 'Zpracování údajů z kontaktních formulářů',
  '<p>Tyto zásady vysvětlují, jak zpracováváme údaje z kontaktních formulářů a z navazující komunikace o vaší poptávce.</p>
<h2>Kdo údaje zpracovává</h2>
<p>Správcem je Tomáš Šincl, IČO 29719194, se sídlem Javoříčská 397/14, 784 01 Litovel. S dotazem nebo žádostí se můžete obrátit na <a href="mailto:rb_vp@volny.cz">rb_vp@volny.cz</a>.</p>
<h2>Jaké údaje potřebujeme a proč</h2>
<p>Zpracováváme jméno, e-mail nebo telefon, typ služby, obsah zprávy a případně místo akce, vybraný balíček a další informace, které uvedete. Bez údajů označených ve formuláři jako povinné nemůžeme zprávu vyřídit. Do zprávy uvádějte jen informace potřebné k poptávce.</p>
<p>Pokud nás žádáte o nabídku nebo jiný krok před uzavřením smlouvy s vámi, údaje potřebné k tomuto kroku zpracováváme podle čl. 6 odst. 1 písm. b GDPR. U obecných dotazů nebo při komunikaci se zástupcem firmy je naším oprávněným zájmem zprávu vyřídit a vést související komunikaci podle čl. 6 odst. 1 písm. f GDPR. Na stejném základě chráníme formulář před spamem a zneužitím. Pokud vznikne zakázka, potřebné údaje zpracováváme také k plnění smlouvy a v rozsahu stanoveném předpisy ke splnění povinností, například účetních a daňových.</p>
<h2>Kdo má k údajům přístup</h2>
<p>K údajům mají přístup osoby pověřené vyřizováním poptávek a poskytovatelé hostingu a e-mailových služeb v rozsahu potřebném pro provoz webu a doručení zprávy. Vyžaduje-li to právní předpis, mohou být příjemci i příslušné orgány veřejné moci.</p>
<h2>Jak dlouho údaje uchováváme</h2>
<p>Zprávy a související komunikaci uchováváme v archivu formuláře a podle způsobu doručení také v e-mailové schránce. Dobu uchování určuje stav poptávky, případné trvání zakázky, doba potřebná k ochraně nebo uplatnění nároků a příslušné zákonné lhůty. U nevyžádaných zpráv je rozhodující doba potřebná k ochraně formuláře před zneužitím.</p>
<h2>Jaká máte práva</h2>
<p>Máte právo požádat o přístup k údajům, jejich opravu, výmaz nebo omezení zpracování. U automatizovaného zpracování na základě smlouvy nebo kroků před jejím uzavřením se může uplatnit i právo na přenositelnost. Proti zpracování založenému na oprávněném zájmu můžete vznést námitku. Práva můžete uplatnit e-mailem u správce. Stížnost můžete podat u <a href="https://uoou.gov.cz/">Úřadu pro ochranu osobních údajů</a>.</p>
<p><a href="/kontakt#kontakt-poptavka">Zpět na kontaktní formulář</a></p>', 2, 1
FROM pages p
JOIN templates t ON t.id = p.template_id AND t.name = 'Ochrana osobních údajů – poptávky'
JOIN sites s ON s.id = p.site_id
LEFT JOIN content_blocks existing ON existing.page_id = p.id AND existing.block_key = 'body'
WHERE p.slug = 'ochrana-osobnich-udaju'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND existing.id IS NULL;
