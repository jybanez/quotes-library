# Public Quotes Library prototype

Task 519 supplies the public reading routes and a replaceable layout for design review. The fixture server listens on the WampServer host’s loopback interface. Open these URLs from that machine. All sample wording, names, profiles, and images are test fixtures.

| Surface | Prototype URL |
| --- | --- |
| Featured quote and categories | [Library](http://127.0.0.1:8519/library) |
| Category | [Growth & Learning](http://127.0.0.1:8519/library/category/growth) |
| Quote with attribution and public source | [Quote 1](http://127.0.0.1:8519/library/quote/1) |
| Display-only quote | [Quote 2](http://127.0.0.1:8519/library/quote/2) |
| Withdrawn quote | [Quote 4](http://127.0.0.1:8519/library/quote/4) |
| Author with portrait and multiple works | [Mara Vale](http://127.0.0.1:8519/library/author/1) |
| Author with one quote and no public image | [Lin Calder](http://127.0.0.1:8519/library/author/2) |

## Eligibility and launch boundary

Migration `007_public_library.php` adds separate display and attributed-copy purposes to territory rights review. It also adds a scoped public quote listing and scoped public author profiles. The live application account can read these public records. Publication and profile approval remain separate from ordinary source and rights decisions.

The prototype serves the configured Philippine, English scope. Request parameters cannot expand that scope. A quote needs current verified source and attribution, current editorial approval, valid unrestricted public-display clearance, a category, and a listing approved for the same territory and source review version. Diary pack and share-card grants remain separate. The attributed-copy action rechecks display and copy eligibility at request time. If copy clearance is absent, the card keeps the share-link action and omits the copy action.

Only an explicit public source link is rendered. Private evidence and original research labels stay in the back office. Published author biographies require a separate approval. Portraits require recorded clearance, a credit, and a current expiry if one is set. Author pages show eligible quotes grouped by work. Where an author has no eligible quotes in the scope, the route returns 404. A previously listed quote withdrawn in the scope keeps its URL with a 410 notice and no quote text.

The prototype requires loopback access, an isolated sandbox schema, and an explicit prototype configuration. The live site now uses the [Publisher website workflow](WEBSITE_PUBLICATION.md). Visitors with an indeterminate territory see the empty catalog.

## Design review

- Decide how much of the first screen goes to the featured quote versus category discovery, and how prominently to place **Show another quote**.
- Review the placement of **Open quote**, **Share quote link**, and **Copy with attribution**. Sharing uses the exact quote permalink on every surface. Keep the explicit Copy link action and its result discoverable.
- Review the source detail layout, work grouping, and treatment of authors without an approved portrait or biography. Keep API documentation and sign-in secondary to quote discovery.

## Verification

Migration 007 applied successfully and reran without further changes. Live LAN HTTPS checks passed for reviewer, publisher, and customer sign-in, the publisher’s Diary scope preview, customer key creation and revocation, and an authenticated v1 read. The production library route returned 404. Original live intake digests matched the established 2,928-candidate baseline.

The isolated Edge checks covered featured rotation, category browsing, zero and one-quote states, desktop and mobile rendering, quote and author permalinks, native share payload and explicit link copying, attribution and translator in copied text, display-only copy denial, a 410 withdrawal, positive portrait and biography approval, and one author with no approved image. Diary-only, wrong-territory, expired, unlisted, and unverified records remained unavailable. The fixture schema and loopback reviewer URLs were retained for design review.
