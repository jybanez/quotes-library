# Staff research preview

The research preview is deployed on the Quotes Library LAN HTTPS host for task 530.

1. Open [Quotes Library](https://quotes.wizaya.com/) and sign in with an active administrator, reviewer or publisher account.
2. Open [Dashboard](https://quotes.wizaya.com/dashboard/) and select **Enter staff research preview**. The setting applies to the current browser session.
3. Browse from Discover to a category, quote, or author. **Share** opens the device share sheet with the normal HTTPS quote permalink on a supported browser. The permalink opens the research quote in an opted-in staff session.
4. Select **Exit research preview** in the library header or sign out from the Dashboard. To enter again, return to the Dashboard and opt in.

## Data and limitations

The preview reads 2,928 existing quote records through separate draft links to 421 author research profiles. The private registry stages 426 profiles in total. The five historical-pilot-only profiles have no annual quote links and are omitted from the author index. Quote permalinks use the original numeric IDs. Research author pages use the numeric part of each registry ID.

Draft attribution and profiles are marked pending review. Authors with a staged research portrait show a thumbnail in the index and an image with source credit on the profile. Other authors use initials. Profiles display the supplied draft biography or description when available. See [Research author portraits](RESEARCH_PORTRAITS.md) for the source register and operator details. Quote pages show the quote, linked author and sharing controls. A sourced portrait links to its credit on the author profile. Copy uses the visible quote text and displayed author and includes “Attribution pending review”. A successful copy shows the “Quote and Attribution copied” toast. Copy errors appear by the actions. Share sends the canonical permalink to the device share sheet. Reader reflections are unavailable. This mode uses live candidate and author research data and has no simulated submissions or approval workflow.

The guest and customer library, fictional team catalog, API key portal, production API and packs operate independently. Research pages send private no-store and noindex headers. Dashboard opt-in requires a current staff account, a session CSRF token and the operator’s current generation.

## Quote source citations

Quote detail and the homepage featured quote show the source title and documented original date under the author when available. The homepage shows a portrait beside the byline when the active view has one. Reviewers can leave **Original source date** blank or record a four-digit year or full ISO date. The evidence history preserves the entered precision. An approved website listing supplies its own public source link.

In staff research, the featured quote, quote detail, and author quote cards show recorded work or evidence when present, regardless of source verification status. A staged citation is used when recorded work or evidence is absent. Dataset-only records show **Import source**, with the dataset and record ID when available. This label identifies the import provenance. Dates appear only when documented for the source. An import timestamp is never used as a source date.

For research quote [2786](https://quotes.wizaya.com/library/quote/2786) (WISDOM-220), the [November 5, 1855 letter to Isham Reavis](https://papersofabrahamlincoln.org/documents/D200867) is staged as a possible source pending review. The quote page shows the linked letter title and date beneath the author, with review status indicated by the staff preview banner. The archive transcription has “any other one thing”, while the candidate has “any one thing”. The staff preview citation is associated with the candidate identifier and exact text digest. It does not write a work link, source date, or approval to the candidate record.

For [quote 2371](https://quotes.wizaya.com/library/quote/2371) (RESILIENCE-171), the candidate sentence matches the [Introduction to The Guide for the Perplexed](https://en.wikisource.org/wiki/The_Guide_for_the_Perplexed_(Friedlander)/Introduction). The citation shows 1904 as the year of Friedländer’s English second edition. The digitized title page is from the 1910 reprint. [Edition front matter](https://en.wikisource.org/wiki/The_Guide_for_the_Perplexed_(Friedlander))

For [quote 2323](https://quotes.wizaya.com/library/quote/2323) (RESILIENCE-123), the corresponding French passage is in the “Charron” entry, volume 5, page 98 of the 1820 edition of Pierre Bayle’s *Dictionnaire historique et critique*. The English translation and its edition are unresolved. The citation labels 1820 as the French edition year. [Scanned page and transcription](https://fr.wikisource.org/wiki/Page:Bayle_-_Dictionnaire_historique_et_critique,_1820,_T05.djvu/108)

### Stored citations

Migration 014 adds `sources` and `quote_sources`. A source describes the cited material and can be reused across quotes. Each quote link records its locator, evidence, match to the candidate text, and citation status. The staff preview uses an eligible database citation when recorded work and evidence are absent. The import dataset fields remain on the quote.

Running `bin/migrate.php` also checks the three original staged citations against the current candidate texts. Reruns preserve existing links and their statuses. On an empty catalog the backfill skips absent candidates. Run the command again after import to stage any matching entries.

## Source link clicks

Quote source links open their HTTPS destinations in a new tab. The browser makes a separate same-origin request to count a link activation. The count does not depend on the external page loading. A blocked or failed tracking request leaves navigation available.

The live database stores UTC daily counts in `quote_source_clicks`. The key contains the view, quote ID and SHA-256 of the exact source URL. Public and staff research views use separate keys. Team and loopback fixtures use their isolated databases. The aggregate table contains no account ID, IP address, cookie, user agent or individual event row.

To look up a particular source in the staff research view, use the quote ID and the URL displayed on the quote page.

```sql
SELECT click_day, click_count
FROM quote_source_clicks
WHERE view_scope = 'research'
  AND quote_id = 2786
  AND source_sha256 = UNHEX(SHA2('https://papersofabrahamlincoln.org/documents/D200867', 256))
ORDER BY click_day DESC;
```

## Operator control

The preview is enabled when `C:/wamp64/private/quotes/research-library-generation` contains a fresh 64-character lowercase hexadecimal generation. To disable it, move that file out of the way. Requests made after disable lose research access immediately. To enable it again, create a file containing a new generation, for example with this PowerShell command.

```powershell
$researchBytes = [byte[]]::new(32)
[Security.Cryptography.RandomNumberGenerator]::Fill($researchBytes)
[IO.File]::WriteAllText('C:/wamp64/private/quotes/research-library-generation', [Convert]::ToHexString($researchBytes).ToLowerInvariant())
```

Staff must opt in again after re-enabling. Disabling the preview leaves its staging data available for later review. Migration 009 creates the staging tables and grants the application read access. With the approved registry JSON stored outside the document root, an operator can run `bin/stage-research-authors.php` with the JSON path. The staging command verifies the expected totals and identities. Re-running with the same data verifies the existing staging and leaves it in place.

## Deployment verification

Verified on the deployed LAN HTTPS host with desktop Edge and emulated mobile viewport and touch. Checked the eight category scenes, 366 quotes per category, quote rotation, author detail and initials, canonical link sharing, copy and portrait denial, missing source and reflections, separate staff and customer sessions, guest access, exit, logout and operator disable. Tested the signed-in customer API Manual and bearer-key scope with no production release. No physical phone or device-native share sheet was used. The original quote and related catalog data matched their baseline digests, with all 2,928 quote records retaining their candidate, pending, unreviewed and internal-only states.
