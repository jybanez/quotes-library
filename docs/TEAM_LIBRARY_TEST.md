# Team test catalog on Quotes HTTPS

Open the [team test catalog](https://quotes.wizaya.com/team-preview/). It uses the deployed Quotes Library pages and the fictional #526 fixture catalog.

## Access and exit

1. Sign in with an existing active Quotes administrator, reviewer, or publisher account.
2. On the dashboard, choose **Open team test catalog**, or reopen the team URL.
3. Choose **Leave team catalog** to return to the normal public homepage. The existing account session remains available.

A shared quote link from this catalog has a stable URL without category context. It opens only for a signed-in staff account. Signed-out requests receive HTTP 401. Customer accounts receive HTTP 403. Every response under the team entry point includes `noindex, nofollow` and disables caching.

| Scenario | URL |
| --- | --- |
| Discovery and all eight scenes | [Team discovery](https://quotes.wizaya.com/team-preview/) |
| Category results | [Creativity & Ideas](https://quotes.wizaya.com/team-preview/category/creativity) |
| Portrait, attributed copying and published sample reflections | [Mara Vale’s quote](https://quotes.wizaya.com/team-preview/quote/1) |
| Initials, display-only quote and empty reflections | [Lin Calder’s quote](https://quotes.wizaya.com/team-preview/quote/2) |
| Author and work groups | [Mara Vale](https://quotes.wizaya.com/team-preview/author/1) |
| Withdrawal notice | [Withdrawn quote](https://quotes.wizaya.com/team-preview/quote/4) |

On Lin Calder’s quote, choose **Preview signed-in view** and enter sample text. **Submit for review** shows the pending state, then discards the text. The simulation makes no server submission. On the public homepage, Register still opens the invitation notice for signed-out visitors. The normal public library, API Manual and v1 API retain their existing behavior and eligibility.

## Operator controls

The team entry point requires the protected `team-library.php` config in the WampServer private Quotes directory. To disable the preview, rename it to `team-library.disabled.php`. Restore the original filename to re-enable it. Disabling removes the dashboard link and returns 404 on new requests, including from an existing staff session.

The config selects PH/English and uses the separately scoped, read-only #526 fixture database account. The application confirms the expected sandbox schema before querying. The live user database is used only to authenticate and authorize this entry. No Apache configuration or database migration is required for the team catalog.

## Verification

Edge checks on the actual HTTPS host covered staff access, dashboard entry and exit, guest and customer denial for the homepage and deep quote, copy and portrait URLs, all eight scene assets and category results, featured rotation, canonical share, source, attributed copy, credited portrait, initials, author groups, withdrawal without quote text, and desktop and 390-pixel mobile reflection states. Disabling and restoring the preview was tested with an active staff session.

The normal visitor homepage remained empty. Customer sign-in, API Manual, API-key operations and authenticated v1 checks passed. All 2,928 live research candidates remained internal with matching intake digests, no new territory decisions, and no production releases. Disposable verification accounts and keys were removed.
