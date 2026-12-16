# Ordered work contributors

Migration 112 adds a public work byline, its ordered contributor IDs, and explicit retirement mappings for combined profiles. The application joins an attribution only when both the work ID and the approved source URL match a currently public quote. Existing quote speakers, groups, and the legacy second-author relationship continue to use their existing approval records. All new author links use the canonical profile path. Work credits use publisher order even when that order differs from name or ID order.

## Mapping and activation

For each work, record the approved catalog work ID, exact source URL, publisher byline, and each verified canonical author ID in publisher order. Keep the source byline verbatim in the new attribution record and preserve all existing approval evidence. Reuse the canonical profile for each verified person or named group. A missing individual profile can be created under the normal author review process. Keep unverified names or disputed identities on hold.

For each combined profile, inventory the published work and quote IDs, related canonical links, and portrait record before marking that profile as retired for a work. Validate all contributor IDs, publisher order, quote speakers and source URLs independently. Add the attribution, contributor rows and approved legacy mappings together in one transaction. Profiles still needed by any unrelated public quote continue to resolve normally. When no public author listing remains for the combined profile, its legacy URL temporarily redirects to a public Sources work page, or to the associated quote with the work contributor links when Sources has no work page. These redirects only use currently public records.

Deploy the schema and grant the serving account SELECT on the three migration tables before deploying the code. Review and ship the schema and code before separately activating reviewed mapping rows. Migration 112 and this branch are based on main at `bdbf75436b5eaa76a0c12ccd48edff33c895fdbb`. Revalidate against actual main if the open portrait or other public-library changes land first. The feature has no dependency on the new portrait approvals.

## Rollback

Archive the exact activation rows as part of the release record. To roll back a mapping, transactionally remove its alias rows, contributor rows and then the work attribution row, scoped to its reviewed work ID. Leave all original authors, portraits, work and quote rows, and publication approvals in place. Any new individual author identities can remain as unpublished rows if the rollback removes their only public association. Confirm the old combined author URL and attribution resolve again, old Sources links remain stable, and other approved contributor lists and portraits remain live. Roll back the code first if it needs reverting. Keep the additive tables available for a future retry or remove them only after all serving revisions that read them have been retired and all activation records are backed up.

## Fixtures

The staged pair uses combined catalog author #1611, work #3152 and quote #4098. The official PLOS Biology page gives Callie R. Chappell followed by Louis J. Muglia. IDs #91001 and #91002 are local fixture identities only. The fixture preserves the existing approval attribution, and its new work provenance preserves the publisher byline. [PLOS Biology article](https://journals.plos.org/plosbiology/article?id=10.1371%2Fjournal.pbio.3001992)

The synthetic three-contributor work uses publisher order Zoe, Amir, Bo and a separate quote speaker. The fixtures also exercise an actual named-group attribution path and the existing two-author approval path using synthetic catalog rows.

Use a disposable local MySQL database named `rc1658` on port 18536, with all migrations applied. Point a loopback review runtime at that database and set HTTPS plus the `quotes.wizaya.com` Host in the local request. Run `php tests/ordered-work-contributors-fixture.php` once to seed it. Run the same command with `--verify-rollback` to rehearse a scoped rollback without altering the active fixture. With the review runtime on loopback port 18575, set `QUOTE_REVIEW_PLAYWRIGHT` to the Playwright ESM entrypoint and `QUOTE_REVIEW_CHROMIUM` to an available Chromium executable, then run `node tests/ordered-work-contributors-browser.mjs`. Set `QUOTE_REVIEW_PORT` if using another local port. No production catalog mapping is included in this PR.
