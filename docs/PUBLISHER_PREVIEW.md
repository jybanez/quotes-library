# Editorial review and territory eligibility

Syndicatum task 515 adds editorial dispositions, territory rights decisions and a private publisher preview to the [Quotes back office](https://quotes.wizaya.com/).

## Reviewer permissions

An active reviewer can open a quote and save an editorial disposition with a reason. Use **Mark as duplicate** and enter the canonical quote number when a quote is a merged variant. The canonical quote must be in the same language, and links cannot form chains. Editorial assignments and previous decisions remain visible in the candidate drawer.

An active reviewer needs a separate rights grant to enter a territory rights decision. An authorized operator can grant or revoke access with the WampServer PHP CLI:

```powershell
$quotesPhp = 'C:/wamp64/bin/php/php8.3.28/php.exe'
& $quotesPhp bin/rights-authority.php 'reviewer@example.test' grant
& $quotesPhp bin/rights-authority.php 'reviewer@example.test' revoke
```

Use the real reviewer email and the action that matches the authorization decision. Existing reviewer accounts receive no rights authority by default. Revocation prevents further decisions and preserves the audit history.

A territory decision records the country, use, status, basis, evidence, restrictions, reviewer, UTC decision time and optional expiry. The current decision is the most recent one for that quote, country and use. The application database account has insert and read access to decision history. It cannot edit or delete earlier decisions. The standard quote-level legal status from intake remains independent of the country and use records.

## Publisher preview

Sign in with an active publisher account. Choose a country, language and distribution use. The preview offers Diary offline packs and Diary share cards as separate uses. It shows matching quotes, the first failed eligibility rule for excluded quotes, and the distinct eligible canonical count and gap to 366 for each category. Search and eligibility filters narrow the rows. Coverage always reflects the entire selected scope.

Eligibility requires current source verification and resolved attribution, current editorial approval, and clearance specifically for the selected country and use. A new source review requires renewed editorial and rights decisions. The preview excludes expired or withdrawn clearance, denied or restricted decisions, duplicate variants, withdrawn quotes, and uncategorized quotes. Expiry runs through the end of the selected UTC date. A clearance carrying restrictions is excluded from this preview until it can be evaluated for the intended use.

The preview performs read-only queries. Release creation, signed packs and the customer API are later work.

## LAN verification

WampServer PHP 8.3 and MySQL 8.4 applied `004_publisher_review.sql`. A second migration run applied no new migration. The three new tables are InnoDB. PHP and JavaScript syntax checks passed.

| Case | Result |
| --- | --- |
| Editorial and rights decisions | Saved both from Edge over LAN HTTPS and verified the reviewer, time, reason or basis, evidence and decision history. |
| Authorization | Plain reviewers and publishers could not write rights decisions. Revoking a grant blocked the next write from an already signed-in reviewer. Only publishers could read the preview. POST to the preview returned HTTP 405. |
| Eligibility | A Philippine English offline-pack clearance qualified in that scope only. The preview excluded a pending source, expired clearance, cleared duplicate variant, restriction and withdrawn clearance. A French fixture appeared in the French scope. |
| Current approvals | A new source review invalidated editorial approval and clearance. Renewing editorial approval alone did not restore eligibility. Renewing the matching rights decision did. A stale decision write returned HTTP 409. |
| Coverage and integrity | One canonical Hope fixture counted once, with a gap of 365. The preview left the fixture state unchanged. Removing the disposable accounts and rows returned the original table digests to the established baseline. All 2,928 imported quotes remain internal with their original statuses. |
