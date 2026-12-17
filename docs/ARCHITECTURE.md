# Architecture overview

Source-level overview as of 2026-12-17; not a verified production deployment.

| Layer | Source locations |
|---|---|
| Public discovery | `public/library/index.php`, `app/public-library.php`, `app/public-search.php`, `app/public-sources.php` |
| Accounts | `public/index.php`, `app/customer-area.php`, `app/customer-registration.php`, `app/customer-google.php` |
| Community | `app/quote-engagement.php`, `app/reflection-interactions.php`, `app/reflection-reports.php`, `app/member-profiles.php`, `app/public-collection-comments.php` |
| Creation | `app/customer-collections.php`, `app/customer-quote-cards.php`, `app/customer-media.php`, `public/assets/` |
| Commerce | `app/product-catalog.php`, `app/plan-features.php`, `app/customer-billing.php`, Paddle integration modules |
| Editorial | `app/intake.php`, `app/review.php`, `app/publisher.php`, `app/website-publication.php` |
| Distribution | `public/v1/index.php`, `app/customer-api.php`, `app/catalog.php`, `app/catalog-signing.php` |
| Operations | `database/migrations/`, `bin/`, `tests/` |

PHP renders views and serves action endpoints. Browser JavaScript handles interactive playback, creative editing and other UI behaviors. The database stores application and catalog state. Server-side permissions and plan entitlements govern access. Google sign-in and Paddle billing are external integrations; configuration is deployment-specific.

Serve only the public document root. Keep secrets, private media, internal research and privileged operations out of public access. Treat publication, API delivery and offline distribution as separate rights-controlled channels.

See [development notes](DEVELOPMENT.md), [member profiles](MEMBER_PROFILES.md), [customer API](CUSTOMER_API.md), [catalog releases](CATALOG_RELEASES.md) and [website publication](WEBSITE_PUBLICATION.md). The [historical public library prototype](PUBLIC_LIBRARY.md) records the early fixture and design review.
