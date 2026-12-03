# Quotes Library page loading

Public library routes render the content and metadata in the initial HTML. Staff research and fictional team library routes still load the body from the same URL using `X-Quotes-Library-Fragment`. Public featured quote rotation also uses that fragment request. Each request checks the applicable session and scope. An expired or changed view returns HTTP 409. A direct quote or author URL checks eligibility before returning its status and metadata.

The pinned Helper bundle renders the Navbar and the preview Skeleton. The header stays at the top while scrolling, and Skeleton animation follows the visitor's reduced-motion setting. If preview loading fails, the page displays the runtime error or HTTP status. **Try again** repeats the same body and component loading path.

Share Quote provides a permalink and an explicit **Copy link** action. Eligible quotes also offer **Copy with attribution**. Clipboard and device-share errors appear next to their controls. The temporary research and fictional catalogs retain their independent session and data rules.

Canonical library URLs include `/library/category/growth`, `/library/authors`, `/library/quote/5`, and `/library/author/8`. The fictional catalog uses `/team-preview/` with the same route structure. Legacy page URLs carrying `index.php` return HTTP 308 and preserve the query string. The customer API remains available at its documented `/v1/index.php` base.

For website UI changes, give each Helper component one initialization path and surface the original failure in the UI and console. Preserve deliberate states such as empty catalogs, invitation-only registration, validation feedback, and initials when an approved portrait is unavailable.
