# Batch 07 rollout

This report records the initial staging and territory-based release assessment. The later [owner-approved rollout](BATCH_08_OWNER_ROLLOUT.md) publishes the effective approvals through a separate website path.

The staging run reconciled 66 content approvals against the pinned Batch 07 approved register and master ledger, and nine owner exclusions against the exception register. All 75 original wordings matched the catalog. The approved display wording matched for 65.

| Result | Count |
| --- | ---: |
| Approved manifest rows | 66 |
| Pending quote/source links | 64 |
| Unique citation URLs | 53 |
| Dated source records | 20 |
| Canonical author records | 29 |
| Canonical work records | 53 |
| Approved display attribution strings | 32 |
| Daily-rotation exclusions | 9 |
| Public author biographies or portraits approved | 0 |
| Published quotes | 0 |

The batch stores the approved wording and qualified attribution as evidence and uses the original candidate ID and quote digest for matching. Normalized citations are pending. The 2,928 quote and import provenance records matched the pre-staging digest. Quote reviews, rights decisions, website listings and publication events stayed empty. [Approved register](https://drive.google.com/file/d/1lzgHKxEtLRD_9XOVxO-vVBxIz7_Ti1I6/view) · [Master ledger](https://drive.google.com/file/d/1KO6RW9E0rY_JAJ1aqnAjxdyjVvTAoqlq/view) · [Owner exclusions](https://drive.google.com/file/d/1BMpa6cZkHedUHSFIDwWFrUEEsZ10Zqaj/view)

## Holds and exclusions

- **CREATIVITY-122** remains on wording hold. The approved Bergson text adds the opening clause “For a conscious being,”. The current candidate text and review version are intact. An authorized Reviewer needs to record the exact wording correction and source decision before the quote can advance.
- **CREATIVITY-014** remains on source hold. The independent register's Gutenberg URL is also associated with a 1877 collection, and the master names an 1888 scan. The exact edition/locator pairing needs reconciliation.
- **CREATIVITY-052** has a pending scholarly citation. The source review still needs the primary edition check flagged by Researcher #556.
- **CREATIVITY-001, -042, -075, -086, -088, -093, -094, -095 and -098** have effective daily-rotation exclusions. Prior conditional approval is recorded in the evidence. The candidate ID is the key the offline assignment export checks, so an intake retry cannot remove the exclusion.

At the initial staging checkpoint, Batch 08 added six records to the research handoff and was outside the first cohort. The subsequent owner direction includes effective Batch 08 approvals.

## First PH/English cohort

| Candidate | Evidence for review |
| --- | --- |
| CREATIVITY-011 | Ralph Waldo Emerson, *Prudence*, 1876 Library of Congress scan, printed page 189. The staged source URL identifies the scan. The independent register's alternate web transcription remains in the evidence. |
| CREATIVITY-054 | William James, *The Meaning of Truth*, 1911 edition, chapter 13, pp. 246–247. |
| CREATIVITY-061 | Henry David Thoreau, *A Week on the Concord and Merrimack Rivers*, documented 1849 work, Thursday section. |
| CREATIVITY-101 | Kahlil Gibran, *The Prophet*, original English 1923, *On Teaching*, concluding passage. |

Quotes Researcher #556 supplied portrait evidence for the 29 author profiles and found zero Philippine website-display or public portrait decisions. Five authors already have staff-only portraits, five new photographic candidates and two substitute depictions are available for separate review, four photos need stronger evidence, and thirteen authors can use initials. Public author pages use the canonical author records after a quote becomes eligible and published. Public biographies and photos require their own approvals.

Advance a cohort through an authorized source and editorial review, an authorized `public_web_display` decision for PH and the current source review version, and the Publisher workflow. A rights decision requires the use, territory, supporting basis and evidence, applicable restrictions, and expiry if any. The owner needs to designate an active Reviewer for rights decisions through the existing grant workflow. At publication, the staged URL and qualified byline carry through when the current reviewed quote, author, work and source match the approved staging record.

For guest delivery, the operator needs independently verified direct Apache peer IPv4/IPv6 addresses for PH, confirmation that `REMOTE_ADDR` identifies those peers without trusting forwarded headers, and a guest test from the allowed path and a separate denied path. The existing private exact-address map accepts entries of the form `'<verified direct peer>' => 'PH'`. Indeterminate/shared peers remain unmapped. [Website publication guide](WEBSITE_PUBLICATION.md)

## Staging verification

Migration 015 adds the internal staging and exclusion records. The first dry run proposed 75 records. Apply wrote 66 manifest rows and nine exclusions. The next dry run and apply matched 75 existing records and made no staging writes. The CLI uses the pinned private ledger extract.

```powershell
php bin/stage-approved-rollout.php --dry-run <private-ledger-directory>
php bin/stage-approved-rollout.php --apply <private-ledger-directory>
```

Live guest HTTPS returned 404 for all 66 approved quote links, nine excluded links and 29 staged author links. Homepage, Creativity and Authors loaded with an empty catalog. In a separate fictional fixture, the normal Publisher action returned 201 and the guest homepage, category, quote, author and index returned 200. The matched public source and qualified byline appeared, and unmatched private evidence stayed scoped. The offline assignment snapshot excluded a fixture with an effective owner exclusion while its separately eligible website and share-card scopes still passed.
