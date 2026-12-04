-- Add externally verified facts tied to the exact primary video, not the event date.
SET @portfolio_video_facts_sql := IF(
  EXISTS(SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'portfolio_entries' AND column_name = 'primary_video_facts'),
  'SELECT 1',
  'ALTER TABLE portfolio_entries ADD COLUMN primary_video_facts JSON DEFAULT NULL'
);
PREPARE portfolio_video_facts_stmt FROM @portfolio_video_facts_sql;
EXECUTE portfolio_video_facts_stmt;
DEALLOCATE PREPARE portfolio_video_facts_stmt;

-- Record the FAQ revision only when this migration will change the content.
UPDATE pages p
JOIN sites s ON s.id = p.site_id
SET p.updated_at = CURRENT_TIMESTAMP
WHERE TRIM(BOTH '/' FROM p.url_path) = 'faq'
  AND TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND (
    EXISTS(SELECT 1 FROM faq_items f WHERE f.site_id = p.site_id
      AND ((f.question = 'Za jak dlouho dostaneme hotové fotografie?' AND f.answer = 'Obvyklá doba dodání je podle rozsahu zakázky. Menší focení bývá hotové rychleji, u větších svateb a kombinace foto + video je potřeba počítat s delší postprodukcí.')
        OR (f.question = 'Jak dlouho archivujete hotové výstupy?' AND f.answer = 'Podle zvoleného balíčku archivuji finálně předané výstupy po dobu 2 nebo 5 let. Archivace se vztahuje na hotové předané fotografie a videa, ne na všechny surové záznamy.')
        OR (f.question = 'Je doprava v ceně?' AND f.answer = 'Doprava záleží na místě konání svatby nebo akce. U každé poptávky ji řeším individuálně podle lokality.')
        OR (f.question = 'Jak probíhá rezervace termínu?' AND f.answer = 'Po odeslání poptávky si společně upřesníme datum, místo, rozsah focení nebo natáčení a požadované výstupy. Poté připravím konkrétní nabídku.')))
    OR NOT EXISTS(SELECT 1 FROM faq_items f WHERE f.site_id = p.site_id AND f.question = 'Jak postupovat, když potřebujeme změnit termín svatby?')
  );

UPDATE faq_items f
JOIN sites s ON s.id = f.site_id
SET f.answer = 'Přesný termín předání fotografií a videa vám potvrdíme v nabídce pro vaši svatbu. Záleží na délce focení a na tom, zda objednáváte samostatné focení, video, nebo obě služby.'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND f.question = 'Za jak dlouho dostaneme hotové fotografie?'
  AND f.answer = 'Obvyklá doba dodání je podle rozsahu zakázky. Menší focení bývá hotové rychleji, u větších svateb a kombinace foto + video je potřeba počítat s delší postprodukcí.';

UPDATE faq_items f
JOIN sites s ON s.id = f.site_id
SET f.answer = 'Hotové předané fotografie a videa archivujeme podle balíčku 2 nebo 5 let. Příslušnou dobu si při výběru balíčku potvrďte v nabídce. Surové záznamy nejsou součástí tohoto archivu.'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND f.question = 'Jak dlouho archivujete hotové výstupy?'
  AND f.answer = 'Podle zvoleného balíčku archivuji finálně předané výstupy po dobu 2 nebo 5 let. Archivace se vztahuje na hotové předané fotografie a videa, ne na všechny surové záznamy.';

UPDATE faq_items f
JOIN sites s ON s.id = f.site_id
SET f.answer = 'U kompletního balíčku foto + video je doprava do 80 km zdarma. U balíčku se dvěma kameramany účtujeme 7 Kč za kilometr. Pro ostatní varianty a cesty nad limit si nechte dopravu vyčíslit v nabídce podle místa svatby.'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND f.question = 'Je doprava v ceně?'
  AND f.answer = 'Doprava záleží na místě konání svatby nebo akce. U každé poptávky ji řeším individuálně podle lokality.';

UPDATE faq_items f
JOIN sites s ON s.id = f.site_id
SET f.answer = 'Nejdřív pošlete nezávaznou poptávku s termínem, místem a požadovaným rozsahem. Ověříme dostupnost a připravíme nabídku. Před potvrzením termínu si s námi ujasněte způsob rezervace, případnou zálohu a podmínky změny data.'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND f.question = 'Jak probíhá rezervace termínu?'
  AND f.answer = 'Po odeslání poptávky si společně upřesníme datum, místo, rozsah focení nebo natáčení a požadované výstupy. Poté připravím konkrétní nabídku.';

INSERT INTO faq_items (site_id, question, answer, sort_order, is_active)
SELECT s.id, 'Jak postupovat, když potřebujeme změnit termín svatby?',
  'Ozvěte se nám co nejdřív s původním a novým datem. Ověříme dostupnost nového termínu a domluvíme další postup podle vaší nabídky a sjednaných podmínek.', 130, 1
FROM sites s
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND NOT EXISTS(SELECT 1 FROM faq_items f WHERE f.site_id = s.id AND f.question = 'Jak postupovat, když potřebujeme změnit termín svatby?');

-- Pair, location and date come from the corresponding published case studies and
-- source files. Upload instants were verified on the original YouTube watch pages.
UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = CASE WHEN TRIM(p.description) IN ('Svatební video: Nikola a Jirka Kaňkovští.', '<p>Svatební video: Nikola a Jirka Kaňkovští.</p>') THEN '<p>Nikola a Jirka měli 20. května 2023 obřad i oslavu v Penzionu Fojtství na Svatém Kopečku u Olomouce. Na této stránce si můžete přehrát jejich svatební film.</p><h2>Obřad i oslava na Svatém Kopečku</h2><p>Celý den se odehrál v jednom areálu. V doprovodné realizaci popisujeme zázemí penzionu a to, co při plánování focení a videa ovlivňuje práci na historickém místě u Olomouce.</p><p>Více v článku o <a href="/svatba-penzion-fojtstvi-nikola-jirka">svatbě v Penzionu Fojtství</a>.</p>' ELSE p.description END,
    p.meta_description = CASE WHEN TRIM(COALESCE(p.meta_description, '')) IN ('', 'Svatební video: Nikola a Jirka Kaňkovští.') THEN 'Nikola a Jirka měli 20. května 2023 obřad i oslavu v Penzionu Fojtství na Svatém Kopečku u Olomouce. Na této stránce si můžete přehrát jejich svatební film.' ELSE p.meta_description END,
    p.primary_video_facts = COALESCE(p.primary_video_facts, JSON_OBJECT('embedUrl', 'https://www.youtube.com/embed/C1wL3QFZhn0', 'uploadDate', '2023-06-15T14:34:18-07:00'))
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-nikola-a-jirka-kankovsti'
  AND p.video_url LIKE '%C1wL3QFZhn0%'
  AND p.primary_video_facts IS NULL;

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = CASE WHEN TRIM(p.description) IN ('Svatební video: Ivanka a Lubomír Nevěřilovi.', '<p>Svatební video: Ivanka a Lubomír Nevěřilovi.</p>') THEN '<p>Ivanka a Lubomír se vzali 6. června 2026 v Růžovém údolí v Pivoníně u Zábřehu. Obřad i oslava se konaly ve stejném areálu. Na stránce najdete jejich svatební film.</p><h2>Svatba v prostředí hotelového parku</h2><p>Park a okolní příroda dávají této realizaci konkrétní kulisu. Doprovodný článek přibližuje možnosti svatebního focení a natáčení v areálu u Zábřehu.</p><p>Více v článku o <a href="/svatba-ruzove-udoli-ivanka-lubomir">svatbě v Růžovém údolí</a>.</p>' ELSE p.description END,
    p.meta_description = CASE WHEN TRIM(COALESCE(p.meta_description, '')) IN ('', 'Svatební video: Ivanka a Lubomír Nevěřilovi.') THEN 'Ivanka a Lubomír se vzali 6. června 2026 v Růžovém údolí v Pivoníně u Zábřehu. Obřad i oslava se konaly ve stejném areálu. Na stránce najdete jejich svatební film.' ELSE p.meta_description END,
    p.primary_video_facts = COALESCE(p.primary_video_facts, JSON_OBJECT('embedUrl', 'https://www.youtube.com/embed/L-zaa5hj-aU', 'uploadDate', '2026-07-13T22:19:33-07:00'))
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-ivanka-a-lubomir-neverilovi'
  AND p.video_url LIKE '%L-zaa5hj-aU%'
  AND p.primary_video_facts IS NULL;

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = CASE WHEN TRIM(p.description) IN ('Svatební video: Ester a Tomáš Krůpovi.', '<p>Svatební video: Ester a Tomáš Krůpovi.</p>') THEN '<p>Ester a Tomáš měli 14. října 2023 obřad i oslavu v areálu U Robinsona v Hradečné u Bílé Lhoty. Tady si můžete přehrát jejich svatební film.</p><h2>Říjnová svatba U Robinsona</h2><p>Obřad a oslava na jednom místě omezily přesuny. V doprovodném článku vysvětlujeme, jak na podzim plánujeme krátké portréty ve zbývajícím denním světle a jak ve filmu pracujeme se zvukem obřadu a proslovů.</p><p>Více v článku o <a href="/podzimni-svatba-u-robinsona-ester-tomas">podzimní svatbě U Robinsona</a>.</p>' ELSE p.description END,
    p.meta_description = CASE WHEN TRIM(COALESCE(p.meta_description, '')) IN ('', 'Svatební video: Ester a Tomáš Krůpovi.') THEN 'Ester a Tomáš měli 14. října 2023 obřad i oslavu v areálu U Robinsona v Hradečné u Bílé Lhoty. Tady si můžete přehrát jejich svatební film.' ELSE p.meta_description END,
    p.primary_video_facts = COALESCE(p.primary_video_facts, JSON_OBJECT('embedUrl', 'https://www.youtube.com/embed/su0hKnBnCKw', 'uploadDate', '2023-11-16T05:11:13-08:00'))
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-ester-a-tomas-krupovi'
  AND p.video_url LIKE '%su0hKnBnCKw%'
  AND p.primary_video_facts IS NULL;
