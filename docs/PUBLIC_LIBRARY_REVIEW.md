# Approved Quotes Library design review

Task 526 implements the owner-approved design on the #519 public-web eligibility and discovery foundation. The review runs on the WampServer host’s loopback interface. Open the links from that machine. The original #519 preview remains available separately.

| Review surface | URL |
| --- | --- |
| Discovery and eight scene cards | [Discovery](http://127.0.0.1:8526/library) |
| Topic results | [Creativity & Ideas](http://127.0.0.1:8526/library/category/creativity) |
| Topic-specific featured rotation | [Growth & Learning discovery](http://127.0.0.1:8526/library/discover/growth) |
| Credited portrait, source dialog, published reflections | [Mara Vale’s quote](http://127.0.0.1:8526/library/quote/1) |
| Browsing context and canonical share URL | [Quote 3 from Creativity](http://127.0.0.1:8526/library/quote/3?topic=creativity) |
| Initials, display-only copy, empty and pending reflection states | [Lin Calder’s quote](http://127.0.0.1:8526/library/quote/2) |
| Author and work grouping | [Mara Vale](http://127.0.0.1:8526/library/author/1), [Lin Calder](http://127.0.0.1:8526/library/author/2) |
| Withdrawn quote | [Withdrawal notice](http://127.0.0.1:8526/library/quote/4) |

## Implementation

The page uses the eight AI-generated WebP scenes and the desktop, mobile and card crops from Designer’s [approved task 525 package](https://syndicatum.wizaya.com/files/c7d6ab5e-f58a-4aa8-91d0-1bb986ae6179). The credited Mara Vale portrait is the fictional AI-generated fixture from that package. The scenes are outside the web root and served by the isolated review route. The portrait is served through the existing scoped portrait eligibility path. Public approval for release assets and real portraits remains a launch decision.

The browsing topic controls the art when it matches the quote. Otherwise the page uses the quote’s approved primary category, with a deterministic category fallback for records lacking one. Migration 008 adds the optional primary category to public web listings and enforces category membership. The discovery control updates the text, attribution, topic and read/share links together. Artwork changes only when the resolved topic changes, with an immediate swap under reduced motion.

The clean quote and author URLs preserve the numeric IDs from #519. Old entry-point paths redirect to the clean equivalents within this review deployment. Share uses the query-free canonical quote URL. The attributed-copy endpoint rechecks display and copy rights. Previously public withdrawals retain a 410 notice with the wording, source and reflections withheld.

## Launch dependencies

- The WampServer domain root serves the public design with empty category collections. Sign-in opens a Helpers modal, then routes users to `/dashboard/`. Use `/library/` for secondary library routes on LAN HTTPS. Legacy library page links with `index.php` receive a permanent redirect.
- **Registration** needs an approved destination, account policy and live registration workflow. The review button opens a preview notice. Sign-in uses the existing Quotes portal. API Manual stays in the footer.
- **Reader reflections** needs real account authorization, private persistence for submissions, moderation roles and actions, eligibility checks when publishing or withdrawing a reflection, and an abuse-handling policy. The two published samples are fictional. The pending state runs in browser memory, discards entered text, and makes no submission.
- **Public rollout** requires a supported territory policy and reviewed public listings and assets. The review uses a separate loopback router and database. The Quotes HTTPS vhost routes clean live URLs to the PHP controllers.

## Verification

- Edge at 1440, 390 and 320 pixels. Verified eight scene assets, topic/category continuity, quote rotation, reduced motion, keyboard skip link, source dialog and focus restoration, compact mobile portrait, initials, and no horizontal overflow.
- Verified canonical share and clipboard payloads, attributed copy and display-only denial, links between quotes and authors, two published reflections, the empty state, private pending confirmation, 410 withdrawal, and exclusion of internal fixtures.
- On LAN HTTPS, verified reviewer, publisher and customer access, customer API Manual, customer key creation and revocation, and bearer authentication on the v1 route. The live library returned 404. Migration 008 applied and reran safely. The original 2,928 intake records remain internal with matching digests.
