# Research author portraits

Task 540 stages eight portraits for the live staff research preview. The Authors index uses a small WebP thumbnail. Author and quote pages use the same larger version. The author page shows the image type, attribution, source and reuse information. On a quote page, the portrait links directly to its credit on the author profile. The other 413 quote-linked profiles display initials. Abraham Lincoln appears on page 1 of the index.

| Author | Image and source | Source reuse information |
| --- | --- | --- |
| Abraham Lincoln | [Historical photograph](https://www.loc.gov/item/96522529/). Alexander Gardner, November 8, 1863; later copy print. Library of Congress, LC-DIG-ppmsca-19301. | Library of Congress reports no known restrictions. |
| Pope John XXIII | [Historical photograph](https://commons.wikimedia.org/wiki/File:Kardinaal_Angelo_Giuseppe_Roncalli,_Bestanddeelnr_909-9365.jpg). Unknown photographer / Anefo, 1958. Nationaal Archief, 909-9365. Cropped archival photograph. | [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/) |
| Ralph Waldo Emerson | [Historical photograph](https://commons.wikimedia.org/wiki/File:Southworth_and_Hawes_-_Ralph_Waldo_Emerson_(Zeno_Fotografie).jpg). Southworth & Hawes, 1857. Zeno Fotografie reproduction via Wikimedia Commons. | [Public Domain Mark](https://creativecommons.org/publicdomain/mark/1.0/) |
| Rabindranath Tagore | [Historical photograph](https://www.loc.gov/pictures/item/2014702152/). Bain News Service collection, circa 1915–1920. Library of Congress, LC-DIG-ggbain-22213. | Library of Congress reports no known restrictions. |
| Plato | [Historical depiction · Roman marble bust](https://commons.wikimedia.org/wiki/File:Marble_bust_of_the_Greek_philosopher_Plato,_Roman_copy_(1st_century_CE)_of_an_original_(350-340_BCE)._Altes_Museum,_Berlin.jpg). Photograph by Osama Shukir Muhammed Amin FRCP(Glasg), 2019. Roman copy of an ancient Greek portrait, Altes Museum, Berlin. Resized WebP; displayed with a crop. | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) |
| Henry David Thoreau | [Historical photograph · Daguerreotype](https://commons.wikimedia.org/wiki/File:Henry_David_Thoreau.jpg). Benjamin D. Maxham, June 1856. Reproduction via Wikimedia Commons. | [Public Domain Mark](https://creativecommons.org/publicdomain/mark/1.0/) |
| Arthur Schopenhauer | [Historical photograph](https://commons.wikimedia.org/wiki/File:Arthur_Schopenhauer_by_J_Sch%C3%A4fer,_1859b.jpg). Johann Schäfer, March 1859. Frankfurt am Main University Library via Wikimedia Commons. | [Public Domain Mark](https://creativecommons.org/publicdomain/mark/1.0/) |
| Helen Keller | [Historical photograph](https://www.loc.gov/item/2014692492/). Bain News Service collection, circa 1913. Library of Congress, LC-DIG-ggbain-12475. | Library of Congress reports no known restrictions. |
| William Shakespeare | Initials. The [National Portrait Gallery](https://www.npg.org.uk/whatson/exhibitions/2006/searching-for-shakespeare.php) describes the evidence for identifying the sitter in the Chandos portrait. | Sitter identity needs review. |

The [1959 Venice portrait of Pope John XXIII](https://commons.wikimedia.org/wiki/File:Pope_John_XXIII_-_1959.jpg) is attributed to the Patriarchate of Venice on Commons, with an unknown photographer. The file page gives creation year and public-domain tags but supplies no archival item identifier or first-publication record for the reuse claim. Profile 371 uses the CC0 Nationaal Archief/Anefo photograph listed above.

The Tagore and Keller selections use Library of Congress collection records in place of the registry image links. Plato is identified as a historical depiction. The source and attribution information for the resized CC BY-SA 4.0 versions is visible on Plato’s profile.

## Deployment

Store the assets in `C:/wamp64/private/quotes/research-portraits` outside the Apache document root. The manifest keys are the numeric research author IDs, and the associated source entries contain `source`, `kind`, `credit`, `rights` and nullable `license` fields. Each entry requires an `ID.webp` profile image and an `ID-thumb.webp` thumbnail. The supplied files have maximum long edges of 640 and 160 pixels respectively. Keep originals outside the document root.

The author route requires the existing staff opt-in and an eligible research author in the session’s catalog. Image responses carry private no-store and noindex directives. Public portrait clearance remains in the public author profile workflow.

## Verification

Edge on the deployed HTTPS host decoded all eight thumbnail/profile pairs at 1440 pixels, plus Lincoln and Pope John XXIII at an emulated touch viewport of 390 pixels. Lincoln was fourth on page 1 and loaded at 135 × 160 pixels for the thumbnail and 541 × 640 pixels for the profile. Pope John XXIII loaded at 139 × 160 and 500 × 575 pixels. The fallback initials rendered in the list and on the profile.

Direct research asset requests returned HTTP 404 for guests, customers and staff before opting in and after exiting. Opted-in requests returned WebP with `private, no-store` and `noindex, nofollow`. The team catalog’s cleared fixture portrait returned HTTP 200 in its separate scope. The production public portrait, publication-event and rights-decision tables each had zero rows.

For task 541, Edge at 1440 pixels and at an emulated touch viewport of 390 pixels decoded matching assets on the quote and author pages for Lincoln (1558 and 153), Pope John XXIII (1103 and 371), and Plato (69 and 4). Both views provided the same portrait source and reuse information. Quote 1119 showed initials for A. P. J. Abdul Kalam. Canonical quote URLs resolved for opted-in staff. Guests, customers and staff before opt-in received HTTP 404 for the test quote URLs and both research image variants. The cleared team fixture portrait still loaded.
