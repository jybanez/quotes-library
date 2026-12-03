# Quotes InnoDB migration

Syndicatum task 514 migrated `wizaya_quotes` on WampServer MySQL 8.4.7, port 3306, on 23 November 2026. The shared server default stayed MyISAM. The live schema and application grants were preserved. New Quotes installations explicitly create InnoDB tables.

## Verification

| Check | Result |
| --- | --- |
| Preflight | 2,928 distinct candidate IDs, 366 per category, eight intake batches, four active accounts with one of each role, zero review events, and zero orphans across the ten relationships. |
| Maintenance and backup | The Quotes endpoint returned HTTP 503 and existing database sessions drained before the backup. The MySQL dump restored into an isolated schema with matching row counts and checksums. Migration and rerun passed on that restore. A fresh schema also passed under the unchanged MyISAM server default. |
| Live schema | Ten InnoDB tables and all ten expected foreign keys. MySQL rejected an invalid reference for each foreign key with error 1452 under the application account. |
| Transactions | An invalid category insert rolled back the preceding author, work, and quote inserts. No fixture rows persisted. |
| Row integrity | Preflight, restored copy, migrated copy, live result, migration rerun, and final LAN verification matched across the original rows. All 2,928 retained source status `candidate`, editorial status `pending`, legal status `not_reviewed`, and publication status `internal_only`. |
| LAN HTTPS | Edge signed in as a disposable reviewer and displayed 2,928 rows across 147 grid pages. The 59 authenticated queue responses at page size 50 returned all 2,928 distinct IDs. Opening a candidate worked. Cleanup restored the original four accounts and checksum. |

SHA-256 row digests were computed from UTF-8 JSON row serialization, ordered by each table’s primary key with database timestamps read in UTC. The check of migration history includes the original two rows. Migration 003 was recorded separately.

| Data | Matching pre/post SHA-256 |
| --- | --- |
| Quotes, including content, source provenance and statuses | `02b41fbbc7c27389d129022da3382223f406f8edd2136032dad15b70e7bca0d8` |
| Quote-to-category memberships | `903e49660e7de2174262614b3abf7c4006356cd5cad7cb492913854d163c352a` |
| Import batches and reports | `655ff1a24f8b56996737b32921d90f843083c86a60636b3ad731742cf403bf7b` |

## Backup and recovery

The task backup and checksum manifests are in the executing account’s `%LOCALAPPDATA%\Wizaya\Quotes\Backups` directory, outside Apache’s document root. The directory ACL limits access to the executing administrator, local Administrators, and SYSTEM. The backup includes user password hashes. Keep it in that protected location.

- Backup file `task-514-pre-innodb.sql`, size 2,048,684 bytes.
- Backup SHA-256 `e39faf4ae7b696b841014acf8ae9d105f862a04057b51837ee20cd0160d3848d`.
- Row digests `task-514-before.json` and `task-514-after.json`. Application grants are recorded in `task-514-before-grants.txt`.

For a future cutover, create `config/maintenance.flag`, confirm HTTPS returns HTTP 503, and wait for any existing Quotes database sessions to finish. Run `bin/migrate.php` with the WampServer PHP CLI after taking a consistent backup. If a DDL step is interrupted, keep maintenance enabled, verify the live row digests and constraints against the backup baseline, and rerun once the cause is resolved. The migration checks existing engines and foreign keys before applying each change. Remove the maintenance marker after the data checks and application grants pass, then verify reviewer sign-in and the queue.

To restore the pre-migration backup for recovery, verify its file hash and import it into a new, empty MySQL schema. The dump has no schema selection or table-drop statements. From the MySQL 8.4 client connected to that recovery schema, run `source` with the absolute path to the SQL file. Verify its row digests and review newer writes before authorizing any switch of the live application to a recovered copy. This snapshot contains the prior MyISAM schema. Apply the InnoDB migration to the recovered copy and check its constraints before using it for live writes. The original dump is retained independently of any recovery rehearsal.
