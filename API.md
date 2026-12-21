# API

REST API je dostupne na `/api/v1/*`. Vsechny endpointy vraceji JSON a vyzaduji autentizaci klicem z `.env`.

## Interni verejne beacon endpointy

`POST /api/visit`, `POST /api/cookie-reject-all` a `POST /api/tracking-event` volá frontend stejného originu před založením session. Jsou oddělené od autentizovaného REST API.

- `POST /api/visit` ukládá podrobné měření, pokud je povolené pro daný web, JSON obsahuje `a=1` a jeho `v` odpovídá hodnotě cookie `cms_vid`. Odpověď `204` zahrnuje úspěšný zápis i požadavky zahozené kvůli nastavení, souhlasu nebo neplatnému vstupu. Jiná metoda vrací `405`, překročený limit `429`.
- `POST /api/cookie-reject-all` přijímá prázdný požadavek při kliknutí na „Odmítnout vše“. Frontend ho posílá bez cookies, referreru a těla. `204` potvrzuje zvýšení denního součtu, `400` označuje tělo nebo query, `403` cizí origin, `405` jinou metodu a `503` nedostupný součet.
- `POST /api/tracking-event` přijímá nejvýše 1 024 bajtů JSON ve tvaru `{"e":"phone_click","p":"/kontakt","a":1}`. Název musí být v `GtmEventCatalog`, cesta nesmí mířit do `/admin` a `a` označuje výslovný analytický souhlas. Parametry GTM eventu se neposílají ani neukládají.

Odpovědi `/api/tracking-event` jsou `204` pro uloženou nebo záměrně ignorovanou událost, `400` pro neplatné tělo, `403` pro cizí origin, `405` pro jinou metodu, `429` při překročení limitu a `503` při chybě DB nebo chybějícím tajném klíči. Endpoint eviduje odeslání do `dataLayer` či `gtag`.

## Autentizace

```env
API_KEY=<vygeneruj: php -r "echo bin2hex(random_bytes(32));">
```

Podporovane zpusoby:

| Zpusob | Format |
| --- | --- |
| Header | `X-Api-Key: {klic}` |
| Bearer token | `Authorization: Bearer {klic}` |

Neplatny nebo chybejici klic vraci `401 Unauthorized`.

## Spolecne konvence

- `POST` a `PUT` pro JSON endpointy cekaji `Content-Type: application/json`
- upload medii pouziva `multipart/form-data`
- `PUT` ma patch-like semantiku; chybejici pole se zachovaji
- duplicitni slug vraci `409 Conflict`
- chybejici povinne pole vraci `400 Bad Request`
- nenalezeny zdroj vraci `404 Not Found`
- `OPTIONS` vraci `204 No Content`; CORS hlavicka `Access-Control-Allow-Origin` se posila jen pro origin odpovidajici `APP_URL`

## Dostupne endpointy

### Logy záloh

`GET /api/v1/logs/backups?date=YYYY-MM-DD&limit=50` vrací výsledky automatických běhů zálohování od nejnovějšího. Používá stejné ověření klíčem jako ostatní endpointy a posílá `Cache-Control: no-store`. Výchozí datum je dnešek v UTC. Limit je 1 až 100 záznamů, výchozí hodnota 50.

Odpověď obsahuje `date`, pole `entries` a příznak `truncated`, pokud existují starší záznamy mimo vrácený výřez. Každý záznam má `time` v UTC, `status` (`ok` nebo `failed`), názvy `daily` a `weekly` (při selhání `null`) a `created_daily` (boolean). Den bez záznamu vrací prázdné pole. Podrobnost chyby zůstává na stderr cronu. Endpoint čte pouze strukturované logy záloh.

Chyby vrací `401` pro chybějící nebo neplatný klíč, `400` pro neplatné datum či limit, `405` pro nepodporovanou metodu a `503` při chybě čtení logu.

### Historie health checků

`GET /api/v1/logs/health?status=unhealthy&limit=20` vrátí poslední neúspěšné kontroly. Podporuje stejné ověření klíčem jako logy záloh. `status` může být `all` (výchozí), `healthy` nebo `unhealthy`. Volitelné `date=YYYY-MM-DD` omezí výsledky na jeden den UTC. `limit` je 1 až 100 a výchozí hodnota je 50.

Záznamy v `entries` jsou od nejnovějšího. Obsahují `checked_at` v UTC, `status`, `http_status`, `response_time_ms`, `database_status`, `source` a `error_code` (například `network_error`, `http_503`, `invalid_json` nebo `health_unhealthy`). `truncated` hlásí další odpovídající záznamy mimo limit. `latest_checked_at` ukazuje čas poslední uložené kontroly bez ohledu na filtr. `stale` je pravda, pokud žádná uložená kontrola neexistuje nebo je starší než 20 minut.

Endpoint vrací `400` při neplatném filtru, `401` bez platného klíče, `405` pro jinou metodu a `503` (`health_log_unavailable`), když databázovou historii nelze načíst. Výsledky dočasně uložené mimo databázi se zobrazí po jejich uložení do historie při dalším běhu cronu.

### Návštěvy vyhledávacích AI botů

`GET /api/v1/logs/crawlers?date=YYYY-MM-DD&bot=OAI-SearchBot&limit=100` čte dokončené požadavky GET a HEAD z vlastního aplikačního logu CMS. Vyžaduje API klíč a posílá `Cache-Control: no-store`. `date` má výchozí hodnotu dneška v časové zóně aplikace. `bot` přijímá `OAI-SearchBot`, `Claude-SearchBot` nebo výchozí `all`. Limit je 1 až 100 a výchozí hodnota 50. Pro více dnů volejte každý den samostatně.

`entries` vrací nejnovější záznamy s poli `time`, `bot`, `method`, `source_ip` a `http_status`. Odpověď uvádí `date`, `timezone` a použitý filtr `bot`. Chybějící nebo neplatnou IP adresu či stav značí `null`. Jméno bota vychází z User-Agentu. K potvrzení identity porovnejte zdrojovou IP s publikovanými rozsahy [OpenAI](https://openai.com/searchbot.json) a [Anthropic](https://claude.com/crawling/bots.json).

`log_available=false` znamená, že soubor pro daný den chybí. `scanned_matches` udává počet shod ve zpracované části souboru včetně záznamů mimo limit výstupu. `truncated` hlásí překročení limitu záznamů, `scan_truncated` ořez vstupu na posledních 8 MiB a `malformed_records` počet nečitelných záznamů o dokončení požadavku v této části. Přehled zachytí požadavky, které prošly PHP vstupem CMS. Odpovědi vyřízené přímo hostingem, CDN nebo WAF se v něm neobjeví.

Chyby vrací `400` pro neplatný dotaz, `401` bez platného klíče, `405` pro jinou metodu a `503` (`crawler_log_unavailable`) při chybě čtení.

### Obsah

| Metoda | Endpoint | Popis |
| --- | --- | --- |
| `GET` | `/api/v1/articles` | seznam publikovanych clanku |
| `POST` | `/api/v1/articles` | vytvoreni clanku |
| `GET` | `/api/v1/articles/{slug}` | detail clanku |
| `PUT` | `/api/v1/articles/{slug}` | uprava clanku |
| `DELETE` | `/api/v1/articles/{slug}` | smazani clanku |
| `GET` | `/api/v1/portfolio` | seznam publikovanych portfolio polozek |
| `POST` | `/api/v1/portfolio` | vytvoreni portfolio polozky |
| `GET` | `/api/v1/portfolio/{slug}` | detail portfolio polozky |
| `PUT` | `/api/v1/portfolio/{slug}` | uprava portfolio polozky |
| `DELETE` | `/api/v1/portfolio/{slug}` | smazani portfolio polozky |
| `POST` | `/api/v1/media` | upload jednoho nebo vice souboru |
| `DELETE` | `/api/v1/media/{id}` | smazani media a jeho variant |
| `GET`, `PUT` | `/api/v1/articles/{slug}/tags` | čtení a změna štítků blogového článku |
| `GET`, `PUT` | `/api/v1/portfolio/{slug}/tags` | čtení a změna štítků položky Naše práce |
| `GET`, `PUT` | `/api/v1/media/{id}/tags` | čtení a změna štítků média |
| `GET` | `/api/v1/key` | vrati aktualni API klic po uspesne autentizaci |

## Articles

### Štítky obsahu

Všechny tři cesty používají stejný API klíč jako ostatní endpointy a hledají položku na prvním webu instalace. U článků fungují i koncepty. ID média najdete v odpovědi uploadu nebo v knihovně médií.

Příklad těla požadavku `PUT /api/v1/portfolio/kamila-a-matej/tags` s typem `application/json`

```json
{"tags":["Svatba","Fotografie"]}
```

`PUT` nahradí celý seznam. Předávejte nejvýše 30 neprázdných štítků, každý nejvýše 60 znaků. Opakované názvy se sloučí bez ohledu na velikost písmen. `{"tags":[]}` štítky odebere. Úspěšné `GET` i `PUT` vrátí `id`, `title`, `tags` a u článků také `slug`.

Chybové odpovědi jsou `400` při neplatném JSON, `401` při chybějícím či chybném klíči, `404` při chybějící položce, `405` při jiné metodě, `413` při překročení limitu 16 KiB a `422` při neplatném seznamu štítků.

### `GET /api/v1/articles`

Vraci vsechny publikovane clanky:

```json
{
  "posts": [],
  "total": 0
}
```

### `POST /api/v1/articles`

Telo:

| Pole | Typ | Povinne | Popis |
| --- | --- | --- | --- |
| `title` | `string` | ano | nadpis clanku |
| `slug` | `string` | ne | kdyz chybi, generuje se z `title` |
| `excerpt` | `string` | ne | kratky plain-text popis |
| `content` | `string` | ne | telo clanku, muze obsahovat HTML |
| `status` | `"draft"` / `"published"` | ne | vychozi `draft` |
| `sort_order` | `integer` | ne | rucni poradi ve vypisu; `1` = prvni, `0` = bez rucniho poradi (radi se podle data, za ocislovanymi) |
| `featured_image_id` | `integer` / `null` | ne | medium ID |
| `gallery_ids` | `integer[]` | ne | ID medii do galerie |
| `gallery_sort` | `object` | ne | poradi fotek v galerii jako `{"<media id>": n}`; bez nej plati poradi `gallery_ids` |
| `meta_title` | `string` / `null` | ne | SEO title |
| `meta_description` | `string` / `null` | ne | SEO popis |

Odpoved `201` vraci objekt `Article`.

### `GET /api/v1/articles/{slug}`

Vraci detail clanku podle slugu.

### `PUT /api/v1/articles/{slug}`

Vsechna pole jsou volitelna. Chovani je patch-like: neposlana pole se zachovaji.

### `DELETE /api/v1/articles/{slug}`

Vraci:

```json
{ "success": true, "deleted_slug": "muj-clanek" }
```

### Objekt `Article`

```json
{
  "id": 1,
  "title": "Nazev clanku",
  "slug": "nazev-clanku",
  "excerpt": "Kratky popis",
  "content": "<p>HTML obsah</p>",
  "featured_image_url": "https://example.cz/media/2026/05/foto.webp",
  "meta_title": "SEO title",
  "meta_description": "SEO popis",
  "status": "published",
  "published_at": "2026-05-18 12:00:00",
  "created_at": "2026-05-18 10:00:00",
  "updated_at": "2026-05-18 12:00:00"
}
```

## Portfolio

### `GET /api/v1/portfolio`

Vraci vsechny publikovane polozky:

```json
{
  "entries": [],
  "total": 0
}
```

### `POST /api/v1/portfolio`

Telo:

| Pole | Typ | Povinne | Popis |
| --- | --- | --- | --- |
| `title` | `string` | ano | nazev polozky |
| `slug` | `string` | ne | kdyz chybi, generuje se z `title` |
| `description` | `string` | ne | HTML popis |
| `video_url` | `string` / `null` | ne | jedno video; zkratka za `video_urls` s jednim prvkem |
| `video_urls` | `string[]` / `object[]` | ne | vsechna videa polozky; prvek je bud URL, nebo `{"url": "...", "sort_order": n}`. Hlavni video (dlazdice, lightbox, JSON-LD) je to s nejnizsim cislem. Nepodporovane adresy se zahodi. Kdyz pole neposlete, videa se nemeni |
| `status` | `"draft"` / `"published"` | ne | vychozi `draft` |
| `sort_order` | `integer` | ne | rucni poradi ve vypisu; `1` = prvni, `0` = bez rucniho poradi (zaradi se za ocislovane) |
| `media_ids` | `integer[]` | ne | galerie media ID |
| `media_sort` | `object` | ne | poradi fotek jako `{"<media id>": n}`; bez nej plati poradi `media_ids` |
| `meta_title` | `string` / `null` | ne | SEO title |
| `meta_description` | `string` / `null` | ne | SEO popis |

### `GET /api/v1/portfolio/{slug}`

Vraci detail polozky.

### `PUT /api/v1/portfolio/{slug}`

Vsechna pole jsou volitelna. Neposlana pole zustavaji beze zmeny.

### `DELETE /api/v1/portfolio/{slug}`

Vraci:

```json
{ "success": true, "deleted_slug": "moje-polozka" }
```

### Objekt `PortfolioEntry`

```json
{
  "id": 1,
  "title": "Svatba Jana a Petra",
  "slug": "svatba-jana-a-petra",
  "description": "<p>Popis</p>",
  "video_url": "https://vimeo.com/123456789",
  "video_embed_url": "https://player.vimeo.com/video/123456789",
  "video_thumbnail": "https://example.cz/media/2026/05/foto.webp",
  "videos": [
    {
      "url": "https://vimeo.com/123456789",
      "embed_url": "https://player.vimeo.com/video/123456789",
      "thumbnail": "https://example.cz/media/2026/05/foto.webp",
      "sort_order": 1
    }
  ],
  "photos": [
    {
      "url": "https://example.cz/media/2026/05/foto.webp",
      "alt": "Popis fotky",
      "width": 1920,
      "height": 1080
    }
  ],
  "meta_title": "SEO title",
  "meta_description": "SEO popis",
  "status": "published",
  "sort_order": 0,
  "published_at": "2026-05-18 12:00:00",
  "created_at": "2026-05-18 10:00:00",
  "updated_at": "2026-05-18 12:00:00"
}
```

## Media

### `POST /api/v1/media`

Pouziva `multipart/form-data`.

| Pole | Typ | Povinne | Popis |
| --- | --- | --- | --- |
| `file` nebo `files[]` | `file` / `file[]` | ano | jeden nebo vice souboru |
| `alt_text` | `string` | ano | alt text pro vsechny nahravane soubory |
| `title` | `string` | ne | kdyz chybi, pouzije se `alt_text` |

Aktualne povolene obrazky jsou `jpeg`, `png`, `webp` a `gif`. Video upload podporuje `mp4`, `mov`, `webm`, `avi` a `mkv`; server overuje MIME typ i priponu podle `config/app.php`.

Odpoved:

```json
{
  "results": [
    {
      "success": true,
      "media_id": 42,
      "storage_path": "storage/media/2026/05/foto.webp",
      "url": "/media/2026/05/foto.webp",
      "variant_count": 3,
      "name": "foto.jpg",
      "width": 1920,
      "height": 1080,
      "mime_type": "image/webp"
    }
  ]
}
```

Pri chybe konkretniho souboru vraci polozka `error`.

### `DELETE /api/v1/media/{id}`

Smaze medium vcetne vsech variant ze souboroveho systemu a DB.

## Vedlejsi efekty write operaci

| Operace | Vedlejsi efekt |
| --- | --- |
| `POST` / `PUT` article | sync homepage bloku pres `BlogSyncService` |
| `DELETE` article | odebrani clanku z homepage bloku |
| `POST` portfolio se stavem `published` | publikace statickeho HTML do `storage/published/nase-prace/` |
| `PUT` portfolio se stavem `published` | prepsani publikovanych souboru a sync homepage dlazdic |
| `DELETE` portfolio | smazani publikovanych souboru a sync homepage dlazdic |
| `POST` media | generovani variant `webp`, `medium`, `thumb` a `og`, pokud je dostupne GD |
| `DELETE` media | smazani vsech variant ze souboroveho systemu a DB |

## Hero a thumbnail clanku

`POST` a `PUT` pro blog i portfolio prijimaji volitelna pole
`hero_image_id`, `thumbnail_image_id`, `hero_focus_x`, `hero_focus_y`,
`thumbnail_focus_x` a `thumbnail_focus_y`. Ohnisko kazde osy je cele cislo
0-100. Hodnota `null` u obrazku vybere puvodni zdroj, u osy stred 50 %.
Pri `PUT` se neuvedena pole zachovaji. Explicitni `null` resetuje dane pole.
Stejna pole vraceji i detailove API odpovedi.
