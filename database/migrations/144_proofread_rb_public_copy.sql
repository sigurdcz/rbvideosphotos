-- Update the public RB copy in place and preserve separately edited passages.

UPDATE content_blocks cb
JOIN pages p ON p.id = cb.page_id
JOIN sites s ON s.id = p.site_id
SET cb.content = CASE
  WHEN cb.block_key = 'portfolio_intro' THEN 'Prohlédněte si svatební filmy, svatební a párové portréty nebo rodinné fotogalerie.'
  ELSE REPLACE(cb.content, '<h3>Svatební den – foto + video</h3><p>Vše důležité zachycené v jednom propojeném příběhu.</p>', '<h3>Svatební fotografie a video</h3><p>Fotografie a svatební film objednáte společně.</p>')
END
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND TRIM(BOTH '/' FROM p.url_path) = ''
  AND ((cb.block_key = 'portfolio_intro' AND cb.content = 'Skutečné zakázky z naší databáze Naše práce.')
    OR (cb.block_key = 'home_about_cards' AND LOCATE('<h3>Svatební den – foto + video</h3><p>Vše důležité zachycené v jednom propojeném příběhu.</p>', cb.content) > 0));

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.intro', 'Nejdřív si potvrdíme termín a rozsah focení nebo natáčení. Pak domluvíme průběh zakázky a předání.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.intro')) IN ('Od první zprávy až po předání vašich vzpomínek. Jasný postup, který vám zajistí klid a jistotu v každém kroku.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.steps[0].text', 'Napište nám termín, místo a zda chcete fotografie, video, nebo obojí.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.steps[0].text')) IN ('Napište nám základní představu, termín a místo. Ozveme se co nejdříve zpět.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.steps[1].text', 'Probereme harmonogram a domluvíme se, koho nebo co chcete zachytit.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.steps[1].text')) IN ('Probereme vaše focení, harmonogram dne, důležité momenty a vaše přání.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.steps[2].text', 'Na místě se držíme domluveného plánu. U portrétů vám pomůžeme s postojem a během reportáže fotíme nebo natáčíme průběh.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.steps[2].text')) IN ('V den svatby pracujeme nenápadně a zachytíme emoce, atmosféru i klíčové okamžiky.', 'V den focení nebo natáčení pracujeme nenápadně a zachytíme emoce, atmosféru i klíčové okamžiky.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.steps[3].text', 'Vybereme a upravíme snímky nebo sestříháme video. Hotovou zakázku pošleme v domluveném termínu.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.steps[3].text')) IN ('Pečlivě upravíme fotografie a video a předáme vše v domluveném termínu.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.benefits[0].text', 'Po poptávce vám dáme vědět, zda máme termín volný.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.benefits[0].text')) IN ('Odpovídáme rychle a jsme vždy k dispozici.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.benefits[1].text', 'Předem si domluvíme čas příjezdu a průběh focení nebo natáčení.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.benefits[1].text')) IN ('Víte, co se děje a co vás čeká v každé fázi.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.benefits[2].text', 'Termín předání si domluvíme před zakázkou.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.benefits[2].text')) IN ('Termíny dodržujeme, abyste měli klid.');

UPDATE shared_sections ss
JOIN sites s ON s.id = ss.site_id
SET ss.content_json = JSON_SET(ss.content_json, '$.benefits[3].text', 'Před focením nebo natáčením nám můžete poslat snímky nebo videa, která se vám líbí.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND ss.section_key = 'process_cooperation'
  AND JSON_UNQUOTE(JSON_EXTRACT(ss.content_json, '$.benefits[3].text')) IN ('Každou svatbu bereme jako jedinečný příběh.', 'Každou zakázku bereme jako jedinečný příběh.');

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.meta_title = 'Podzimní svatba Natálie a Davida v Jívové | RB Videos & Photos'
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND p.meta_title = 'Podzimní svatba v Jívové – Natálie a David | RB Videos & Photos';

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Místo obřadu a oslavy – <a href="https://penzionfojtstvi.cz/kontakty/">Penzion Fojtství</a>, E. F. Buriana 91/1, Olomouc-Svatý Kopeček.</p>', '<p>Obřad i oslava se konaly v <a href="https://penzionfojtstvi.cz/kontakty/">Penzionu Fojtství</a>, E. F. Buriana 91/1, Olomouc-Svatý Kopeček.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-nikola-a-jirka-kankovsti'
  AND (LOCATE('<p>Místo obřadu a oslavy – <a href="https://penzionfojtstvi.cz/kontakty/">Penzion Fojtství</a>, E. F. Buriana 91/1, Olomouc-Svatý Kopeček.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Místo obřadu a oslavy – <a href="https://tourism.zabreh.cz/katalog-sluzby-firmy/penzion-ruzove-udoli-2/">Penzion Růžové údolí</a>, Pivonín 40, Zábřeh.</p>', '<p>Obřad i oslavu hostil <a href="https://tourism.zabreh.cz/katalog-sluzby-firmy/penzion-ruzove-udoli-2/">Penzion Růžové údolí</a>, Pivonín 40, Zábřeh.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-ivanka-a-lubomir-neverilovi'
  AND (LOCATE('<p>Místo obřadu a oslavy – <a href="https://tourism.zabreh.cz/katalog-sluzby-firmy/penzion-ruzove-udoli-2/">Penzion Růžové údolí</a>, Pivonín 40, Zábřeh.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Místo obřadu a oslavy – U Robinsona, Hradečná 31, Bílá Lhota.</p>', '<p>Obřad i oslava se konaly U Robinsona, Hradečná 31, Bílá Lhota.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-ester-a-tomas-krupovi'
  AND (LOCATE('<p>Místo obřadu a oslavy – U Robinsona, Hradečná 31, Bílá Lhota.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>U Lucie a Jarka je prostředí důležitá část fotografií. Louky, pole a vzdálená zástavba nejsou jen něco, co se náhodou ocitlo za nimi. U širších záběrů jsem s krajinou počítal jako s částí kompozice. Proto jsem kolem dvojice nechal dost prostoru.</p>', '<p>Širší záběry Lucie a Jarka zahrnují louky, pole i vzdálenou zástavbu. Kolem dvojice jsem nechal dost prostoru, aby se do kompozice vešla i krajina.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'lucie-a-jarek'
  AND (LOCATE('<p>U Lucie a Jarka je prostředí důležitá část fotografií. Louky, pole a vzdálená zástavba nejsou jen něco, co se náhodou ocitlo za nimi. U širších záběrů jsem s krajinou počítal jako s částí kompozice. Proto jsem kolem dvojice nechal dost prostoru.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Vánoční stromečky a dekorace v pozadí nejsou jen výplň prostoru - dávají fotografii konkrétní čas v roce a atmosféru, kterou pak rodina rozezná i za pár let. Snažím se je proto umístit tak, aby doplňovaly rodinu, ne aby ji přebily.</p>', '<p>Vánoční stromečky a dekorace umisťuji do pozadí. V popředí zůstává rodina.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'rodina-vanocni-studio'
  AND (LOCATE('<p>Vánoční stromečky a dekorace v pozadí nejsou jen výplň prostoru - dávají fotografii konkrétní čas v roce a atmosféru, kterou pak rodina rozezná i za pár let. Snažím se je proto umístit tak, aby doplňovaly rodinu, ne aby ji přebily.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Na jednom ze záběrů se novomanželé drží za ruce a pohybují se v tanci přímo uprostřed pole. Nechtěl jsem je zastavovat kvůli technicky přesné póze - šlo mi o to zachytit pohyb v okamžiku, kdy oba ještě nevědí, jak přesně bude fotografie vypadat, a právě proto působí uvolněně.</p>', '<p>Na jednom snímku se novomanželé drží za ruce a tančí mezi klasy. Fotografoval jsem je za pohybu, bez přerušení tance.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-obilne-pole'
  AND (LOCATE('<p>Na jednom ze záběrů se novomanželé drží za ruce a pohybují se v tanci přímo uprostřed pole. Nechtěl jsem je zastavovat kvůli technicky přesné póze - šlo mi o to zachytit pohyb v okamžiku, kdy oba ještě nevědí, jak přesně bude fotografie vypadat, a právě proto působí uvolněně.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Při focení u zdi obvykle hledám rovnou linku, podél které mohu páru navrhnout, kam se postavit, a pak už jen čekám na přirozený moment mezi jednotlivými pokyny. Většina dobrých fotografií u mě vznikne právě v těch mezerách, ne v okamžiku, kdy pár vědomě pózuje.</p>', '<p>U cihlové zdi páru ukážu, kam se postavit. Fotím i mezi jednotlivými pokyny, kdy se pár uvolní.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-cihlova-zed'
  AND (LOCATE('<p>Při focení u zdi obvykle hledám rovnou linku, podél které mohu páru navrhnout, kam se postavit, a pak už jen čekám na přirozený moment mezi jednotlivými pokyny. Většina dobrých fotografií u mě vznikne právě v těch mezerách, ne v okamžiku, kdy pár vědomě pózuje.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Některé svatební dny mají zkrátka své kouzlo. A přesně takový byl i svatební den Natálie a Davida, který jsem měl možnost zachytit 3. října 2026 ve Sportovně střeleckém areálu v Jívové nedaleko Olomouce. Jmenuji se Tomáš Šincl a jako svatební kameraman z Olomouce jsem u toho nemohl chybět.</p>', '<p>Svatbu Natálie a Davida jsem natáčel ve Sportovně střeleckém areálu v Jívové u Olomouce. Z toho slunečného říjnového dne si nejvíc pamatuji dva proslovy.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Některé svatební dny mají zkrátka své kouzlo. A přesně takový byl i svatební den Natálie a Davida, který jsem měl možnost zachytit 3. října 2026 ve Sportovně střeleckém areálu v Jívové nedaleko Olomouce. Jmenuji se Tomáš Šincl a jako svatební kameraman z Olomouce jsem u toho nemohl chybět.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Krásný podzimní den, slunečné počasí a příjemná atmosféra vytvořily dokonalé kulisy pro jejich společný začátek. Všechno do sebe přirozeně zapadalo a celý den plynul přesně tak, jak měl.</p>', '')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Krásný podzimní den, slunečné počasí a příjemná atmosféra vytvořily dokonalé kulisy pro jejich společný začátek. Všechno do sebe přirozeně zapadalo a celý den plynul přesně tak, jak měl.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Od prvních okamžiků bylo cítit, že si Natálie a David svůj den opravdu užívají. Nechyběly úsměvy, emoce, radost ani dojemné okamžiky, které dělají svatbu nezapomenutelnou.</p>', '')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Od prvních okamžiků bylo cítit, že si Natálie a David svůj den opravdu užívají. Nechyběly úsměvy, emoce, radost ani dojemné okamžiky, které dělají svatbu nezapomenutelnou.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<h2>Proslovy, na které se nezapomíná</h2>', '<h2>Svatební proslovy</h2>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<h2>Proslovy, na které se nezapomíná</h2>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Velkou roli sehráli také svědci, kteří byli naprosto sehraní. Jejich dechberoucí proslov patřil k okamžikům, na které se jen tak nezapomíná. Právě takové chvíle dávají svatebnímu dni osobitý charakter a stojí za to je uchovat nejen ve vzpomínkách, ale také ve svatebním videu.</p>', '')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Velkou roli sehráli také svědci, kteří byli naprosto sehraní. Jejich dechberoucí proslov patřil k okamžikům, na které se jen tak nezapomíná. Právě takové chvíle dávají svatebnímu dni osobitý charakter a stojí za to je uchovat nejen ve vzpomínkách, ale také ve svatebním videu.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Při takových chvílích hudbu stahuji. Hlas je to, co si novomanželé ocení za pár let nejvíc, a hudba by z něj udělala kulisu. Zvuk proto hlídám už při natáčení, špatně nahranou řeč už ve střižně nezachráníte.</p>', '<p>Při střihu proslovů stáhnu hudbu, aby bylo řečníkům dobře rozumět. Srozumitelnost hlasu si hlídám už při natáčení.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Při takových chvílích hudbu stahuji. Hlas je to, co si novomanželé ocení za pár let nejvíc, a hudba by z něj udělala kulisu. Zvuk proto hlídám už při natáčení, špatně nahranou řeč už ve střižně nezachráníte.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<h2>Jívová: místo, kam se rád vracím</h2>', '<h2>Sportovně střelecký areál v Jívové</h2>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<h2>Jívová: místo, kam se rád vracím</h2>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Sportovně střelecký areál v Jívové jsem nenavštívil poprvé. Natáčel jsem zde už několik svateb a pokaždé mě toto místo dokázalo něčím příjemně překvapit. Areál slouží přímo svatbám a dalším společenským akcím.</p>', '<p>V areálu v Jívové jsem natáčel také svatby <a href="/svatba-jivova-lucie-miroslav">Lucie a Miroslava</a> a <a href="/zarijova-svatba-jivova-simona-michal">Simony a Michala</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Sportovně střelecký areál v Jívové jsem nenavštívil poprvé. Natáčel jsem zde už několik svateb a pokaždé mě toto místo dokázalo něčím příjemně překvapit. Areál slouží přímo svatbám a dalším společenským akcím.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Každá svatba je jiná, každý pár má svůj vlastní příběh a každá oslava přináší jedinečné okamžiky. Právě to mě na svatebním natáčení baví nejvíce.</p>', '')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Každá svatba je jiná, každý pár má svůj vlastní příběh a každá oslava přináší jedinečné okamžiky. Právě to mě na svatebním natáčení baví nejvíce.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Natálie a Davide, děkuji vám za důvěru a možnost být součástí vašeho krásného dne. Přeji vám, ať je vaše společná cesta plná lásky, radosti a stejně krásných okamžiků, jako byl právě tento říjnový den.</p>', '<p>Natálie a Davide, děkuji vám za důvěru.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Natálie a Davide, děkuji vám za důvěru a možnost být součástí vašeho krásného dne. Přeji vám, ať je vaše společná cesta plná lásky, radosti a stejně krásných okamžiků, jako byl právě tento říjnový den.</p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p><em>Děkuji, že jsem mohl váš příběh zachytit na film.</em></p>', '')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p><em>Děkuji, že jsem mohl váš příběh zachytit na film.</em></p>', p.description) > 0);

UPDATE portfolio_entries p
JOIN sites s ON s.id = p.site_id
SET p.description = REPLACE(p.description, '<p>Další svatby z Jívové jsou ve svatbě <a href="/svatba-jivova-lucie-miroslav">Lucie a Miroslava</a> a v <a href="/zarijova-svatba-jivova-simona-michal">zářijové svatbě Simony a Michala</a>. Ostatní naše práce najdete v sekci <a href="/nase-prace">Naše práce</a>, ceny v <a href="/cenik">ceníku</a> a odpovědi na časté otázky v <a href="/faq">častých dotazech</a>. Máte-li zájem o termín, <a href="/kontakt">napište mi</a>.</p>', '<p>Další ukázky jsou v sekci <a href="/nase-prace">Naše práce</a>. Ceny najdete v <a href="/cenik">ceníku</a> a podrobnosti v <a href="/faq">častých dotazech</a>. Máte-li zájem o termín, <a href="/kontakt">napište mi</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatba-jivova-natalie-david'
  AND (LOCATE('<p>Další svatby z Jívové jsou ve svatbě <a href="/svatba-jivova-lucie-miroslav">Lucie a Miroslava</a> a v <a href="/zarijova-svatba-jivova-simona-michal">zářijové svatbě Simony a Michala</a>. Ostatní naše práce najdete v sekci <a href="/nase-prace">Naše práce</a>, ceny v <a href="/cenik">ceníku</a> a odpovědi na časté otázky v <a href="/faq">častých dotazech</a>. Máte-li zájem o termín, <a href="/kontakt">napište mi</a>.</p>', p.description) > 0);

UPDATE blog_posts b
JOIN sites s ON s.id = b.site_id
SET b.content = REPLACE(b.content, 'Když jsou přípravy, obřad, hostina i večerní program blízko sebe, svatební harmonogram může dýchat. Nemusíme pár odvádět na dlouhé focení právě ve chvíli, kdy se hosté dobře baví. Portréty rozdělíme do několika kratších bloků: pár minut po obřadu, několik záběrů v měkčím odpoledním světle a případně krátký večerní blok.', 'V Penzionu Fojtství plánujeme portréty v krátkých blocích. Fotíme pár minut po obřadu a znovu v odpoledním světle. Podle harmonogramu můžeme přidat i pár večerních záběrů.')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND b.slug = 'svatba-penzion-fojtstvi-nikola-jirka'
  AND (LOCATE('Když jsou přípravy, obřad, hostina i večerní program blízko sebe, svatební harmonogram může dýchat. Nemusíme pár odvádět na dlouhé focení právě ve chvíli, kdy se hosté dobře baví. Portréty rozdělíme do několika kratších bloků: pár minut po obřadu, několik záběrů v měkčím odpoledním světle a případně krátký večerní blok.', b.content) > 0);
