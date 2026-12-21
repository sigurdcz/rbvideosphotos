# Brand fonts

Veřejné šablony načítají fonty z `/assets/fonts/`. Material Symbols Outlined používá podmnožinu ikon webu z [Google Fonts](https://developers.google.com/fonts/docs/material_symbols) a licenci `Apache-2.0-material-symbols.txt`. Ostatní doplněné řezy jsou z repozitáře [Google Fonts](https://github.com/google/fonts/tree/main/ofl), převedené z TTF na WOFF2 pomocí FontTools. Přiložené licence OFL jsou pojmenované podle rodin. Při změně binárního souboru zvyšte verzi v jeho názvu i v CSS kvůli dlouhodobé cache.

Cormorant Garamond italic v4.001 je skutečný statický řez Regular 400, odvozený z oficiálního proměnného fontu. Staré italic soubory měly interně Light outlines, přestože CSS deklarovalo 400. Nový soubor obsahuje celou Unicode mapu (979 znaků), takže české a základní latinské znaky používají tentýž řez. Původní soubory se nepřepisují: hosting cache fontů je immutable.

Zdroj: [Google Fonts Cormorant Garamond](https://github.com/google/fonts/tree/main/ofl/cormorantgaramond), soubor `CormorantGaramond-Italic[wght].ttf`, revize fontu 4.001. Licence: `OFL-cormorantgaramond.txt`.

SHA-256 zdrojového TTF: `0f48ea6abb2084537854f7174c470991a463b13036309e3b50a81511611c530d`.

Reprodukce (jen vývoj, hosting Python nepotřebuje):

```powershell
python -m pip install 'fonttools[woff]==4.65.0'
python scripts/build_cormorant_italic.py downloaded-upstream.ttf
```

CSS používá `font-display: swap`. Golden Bash načítá přednostně českou a latinskou podmnožinu kurzívy stejného řezu. Pro ostatní znaky zůstává k dispozici celý font. Při pomalém načtení ověřit skutečně použitý font, geometrii textu a posuny layoutu v Chrome.

```powershell
python -m fontTools.subset public/assets/fonts/cormorantgaramond-italic-v4.001.woff2 --output-file=public/assets/fonts/cormorantgaramond-italic-v4.001-latin-cs.woff2 --flavor=woff2 '--unicodes=U+0000-024F,U+0300-036F,U+2000-206F,U+20AC,U+2122,U+2212' '--layout-features=*' '--name-IDs=*'
```
