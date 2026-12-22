-- Change only the original fragments from 149, preserving other editorial content.
UPDATE content_blocks c
JOIN pages p ON p.id = c.page_id
JOIN sites s ON s.id = p.site_id
SET c.content = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(c.content,
  '<li><a href="/svatba-nikola-a-jirka-kankovsti">Nikola a Jirka v Penzionu Fojtství</a> na Svatém Kopečku v Olomouci</li>',
  '<li><strong>Nikola a Jirka v Penzionu Fojtství na Svatém Kopečku v Olomouci</strong><br><a href="/svatba-penzion-fojtstvi-nikola-jirka" aria-label="Přečíst článek – Nikola a Jirka v Penzionu Fojtství na Svatém Kopečku v Olomouci">Přečíst článek</a> · <a href="/svatba-nikola-a-jirka-kankovsti" aria-label="Přehrát film – Nikola a Jirka v Penzionu Fojtství na Svatém Kopečku v Olomouci">Přehrát film</a></li>'),
  '<li><a href="/svatba-marketa-a-petr-plaskovi">Markéta a Petr na hradě Šternberk</a> s oslavou v Pasece</li>',
  '<li><strong>Markéta a Petr na hradě Šternberk s oslavou v Pasece</strong><br><a href="/svatba-hrad-sternberk-marketa-petr" aria-label="Přečíst článek – Markéta a Petr na hradě Šternberk s oslavou v Pasece">Přečíst článek</a> · <a href="/svatba-marketa-a-petr-plaskovi" aria-label="Přehrát film – Markéta a Petr na hradě Šternberk s oslavou v Pasece">Přehrát film</a></li>'),
  '<li><a href="/svatba-martina-a-jaroslav-zackovi">Martina a Jaroslav U Robinsona</a> v Hradečné u Bílé Lhoty</li>',
  '<li><strong>Martina a Jaroslav U Robinsona v Hradečné u Bílé Lhoty</strong><br><a href="/svatba-u-robinsona-martina-jaroslav" aria-label="Přečíst článek – Martina a Jaroslav U Robinsona v Hradečné u Bílé Lhoty">Přečíst článek</a> · <a href="/svatba-martina-a-jaroslav-zackovi" aria-label="Přehrát film – Martina a Jaroslav U Robinsona v Hradečné u Bílé Lhoty">Přehrát film</a></li>'),
  '<li><a href="/svatba-ivanka-a-lubomir-neverilovi">Ivanka a Lubomír v Růžovém údolí</a> v Pivoníně u Zábřehu</li>',
  '<li><strong>Ivanka a Lubomír v Růžovém údolí v Pivoníně u Zábřehu</strong><br><a href="/svatba-ruzove-udoli-ivanka-lubomir" aria-label="Přečíst článek – Ivanka a Lubomír v Růžovém údolí v Pivoníně u Zábřehu">Přečíst článek</a> · <a href="/svatba-ivanka-a-lubomir-neverilovi" aria-label="Přehrát film – Ivanka a Lubomír v Růžovém údolí v Pivoníně u Zábřehu">Přehrát film</a></li>'),
  '<p>Ano, jezdíme po Moravě i celé republice. Podívejte se, jak probíhala <a href="/svatba-arboretum-bila-lhota-helena-tomas">svatba v arboretu Bílá Lhota</a> nebo <a href="/svatba-hospudka-ve-stodole-best">oslava ve stodole Bešť</a>.</p>',
  '<p>Ano, jezdíme po Moravě i celé republice. Podívejte se na dvě svatby mimo Olomouc.</p><ul><li><strong>Helena a Tomáš v arboretu Bílá Lhota</strong><br><a href="/svatba-arboretum-bila-lhota-helena-tomas" aria-label="Přečíst článek – Helena a Tomáš v arboretu Bílá Lhota">Přečíst článek</a> · <a href="/svatba-tomas-a-helena-hufovi" aria-label="Přehrát film – Helena a Tomáš v arboretu Bílá Lhota">Přehrát film</a></li><li><strong>Pavlína a Marek ve stodole Bešť</strong><br><a href="/svatba-hospudka-ve-stodole-best" aria-label="Přečíst článek – Pavlína a Marek ve stodole Bešť">Přečíst článek</a> · <a href="/svatba-pavlina-a-marek-krylovi" aria-label="Přehrát film – Pavlína a Marek ve stodole Bešť">Přehrát film</a></li></ul>'),
  'Rozsah i termín předání potvrdíme v nabídce ještě před svatbou.</p>',
  'Rozsah i termín předání potvrdíme v nabídce ještě před svatbou. Přečtěte si, <a href="/proc-mit-svatebni-video">co svatební video zachytí navíc oproti fotografiím</a>.</p>')
WHERE TRIM(TRAILING '/' FROM LOWER(s.domain)) IN ('https://rbvideosphotos.cz', 'https://staging.rbvideosphotos.cz')
  AND p.slug = 'svatebni-kameraman-olomouc'
  AND c.block_key = 'body';
