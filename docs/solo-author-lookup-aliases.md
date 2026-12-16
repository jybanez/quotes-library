# Solo author lookup aliases

Migration 113 adds exact lookup aliases for published author profiles. Search uses the canonical profile ID and name for the result, including when the query is an old handle. Numeric and suffixed legacy URLs use the existing canonical redirect.

## Staged mappings

The mappings below were independently verified in Syndicatum #26727. Stage them in an isolated fixture before any release.

| Profile | Existing lookup | Canonical name | Work IDs | Quote IDs |
| --- | --- | --- | --- | --- |
| 1398 | B722N | Baluku Brian | 2927 | 3866 |
| 1324 | Lady01v | Vanj Padilla | 2851, 3115 | 3788, 3935, 4061 |

The source bylines and approval snapshots retain their existing handles. The work attributions link the canonical profiles using migration 112 and retain the exact publisher byline as provenance. Preserve portrait fields, source URLs, work IDs, quote IDs and all publication records. Keep shared profile #1530 on hold and leave its quote #4012 unchanged.

## Activation and rollback

This change depends on the ordered work contributors draft. Apply migrations 112 and 113 and grant the serving account SELECT on their tables before deploying the application. Activate the verified mappings separately and transactionally. Lock the two author rows and check their prior names exactly. Add normalized old handles as aliases and the approved work-credit rows with the existing source URLs, then change only the two canonical author names.

For rollback, restore the two prior names and remove only the activation-owned lookup and work-credit records, preserving all unrelated mappings. Check both numeric IDs and the old and new slug routes, both search forms, the four quote pages, the three work pages, and the shared-profile hold. No production mapping is applied by either schema migration.
