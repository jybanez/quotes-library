# Wizaya Quote Master Library — Developer Proposal

**Status** Proposed for project kickoff  
**First client** Wizaya Diary  
**Development host** [quotes.wizaya.com](https://quotes.wizaya.com/)

## Objective

Build an independent Quotes Library with a private editorial back office and a read-only API for approved content. Import the research team's initial dataset once. Staff will enter later records by hand and manually verify wording, attribution, category fit, and rights. The application records their decisions and enforces the conditions for publication.

The eight initial categories are Hope & Encouragement, Kindness & Compassion, Growth & Learning, Gratitude, Creativity & Ideas, Peace & Reflection, Resilience, and Wisdom. The research catalogs contain 366 candidates per category, or 2,928 total. The reviewed project documents record zero publication approvals. Treat the initial upload as candidate intake. Use the original import IDs and confirm the exact source files before implementing the import mapping.

## People and responsibilities

| Responsibility | Owner |
|---|---|
| Product priorities, policy decisions, and release go-ahead | Project owner |
| Milestone planning, acceptance criteria, implementation review, and escalation | Planner and reviewer |
| Implementation, migrations, verification, and progress reports to the planner | Quotes Developer |
| Shared component defects and reusable enhancements, as needed | Helper Developer |

Use the Syndicatum project timeline for assignments, implementation updates, review findings, and decisions. Bring the Helper Developer in when a concrete shared-library gap or defect arises.

## Application roles

| Role | Access |
|---|---|
| Administrator | Manage accounts, roles, and categories. Revoke customer keys when required. |
| Reviewer | Import or enter candidates, manage author and work records, review source evidence and editorial fit, and flag rights issues. An explicitly authorized reviewer can record rights decisions. |
| Publisher | Preview and publish eligible catalogs, inspect release history, and issue corrections or withdrawals. |
| Customer | Sign in with email, manage their own API keys, and use those keys to read published content. |

Use a unique normalized email, password hashes, and server-side access checks. Start with administrator-issued invitations. Store API key hashes and display a secret only on creation. Allow multiple active keys for rotation, immediate revocation, and per-key rate limits. Keep raw keys out of logs and store the Diary integration's permanent key on the server.

## Proposed database

| Table or tables | Purpose |
|---|---|
| `users`, `api_keys`, `audit_events` | Accounts, customer keys, and a history of account, key, and publishing actions. Use the authentication implementation's session and invitation storage as needed. |
| `quotes`, `categories`, `quote_categories` | Stable quote IDs, exact wording, language, source evidence, independent source and editorial statuses, and category membership. Record the canonical ID when a reviewer merges a duplicate. |
| `authors`, `author_aliases`, `author_photos` | Author profiles, alternate names, and credited images with source and reuse status. Keep biographical evidence and private working notes in the back office. |
| `works`, `work_contributors` | Books, songs, speeches, poems, and other works, with contributor roles such as author, speaker, lyricist, and translator. |
| `quote_rights`, `quote_review_events` | Current decisions by quote and country, including restrictions and expiry where applicable. Record who made each review decision, when, and why. |
| `import_batches` | Initial upload provenance, summary counts, and the link from each imported quote to its source record. |
| `catalog_releases`, `catalog_release_quotes`, `catalog_revocations` | Versioned releases, immutable published snapshots, and a sequenced correction and withdrawal feed. |

Keep the research author label on imported records and link it to a profile during review. A quote can link to a work and its credited author while recording the exact edition, passage, and attribution wording used. Use an explicit attribution status for documented anonymous quotations and unresolved records. Keep authors and application accounts as independent records.

Apply source, editorial, and territory rights checks when creating a release. Changes to approved wording or attribution require renewed review of the affected decisions. Keep old release snapshots reproducible and communicate corrections and withdrawals through the client feed. Author photos need their own documented reuse status before any public display.

## UI, hosting, and Diary integration

- Use the installed WampServer and the existing LAN HTTPS vhost. Apache serves from `C:/wamp64/www/quotes/public` with the Wizaya wildcard certificate. Keep application configuration, uploads, database migrations, and secrets outside the public directory. Use versioned migrations and a dedicated database account. PHP and MySQL are a practical starting point on this machine. Confirm the PHP application structure and database choice at kickoff.
- Pin the [reviewed helpers.pbb.ph build](https://github.com/jybanez/helpers.pbb.ph/blob/70a47854997fed0526a43e02bed8c416755621af/docs/ui-bundle-standalone.md) and ship its standalone JavaScript and CSS. Use the shared login preset, navigation, remote grid, review drawer and tabs, forms, uploader, dialogs, and feedback. App code owns form submissions, server validation, permissions, and review rules.
- Offer versioned endpoints for categories, published quote metadata, release manifests, signed offline packs, and revocations. Scope catalog eligibility explicitly by territory and language. Diary verifies packs and stores its own date assignments, preferences, favorites, and journal data. Decide how Diary obtains packs before client integration. Options include bundling a signed pack with the app or using Diary's server to authorize downloads.

## Milestones and acceptance

### 1. Intake and manual review

Implement email sign-in and role checks, the import preview and report, manual quote entry, author and work linking, and the review queue. A reviewer can upload the agreed research files, see row-level errors, open an imported candidate, link it to a source, and record a manual source verification decision. Repeating the import creates no duplicate rows. The audit trail identifies the reviewer and preserves earlier decisions. Imported candidates remain internal.

### 2. Publishing and customer API

Complete territory rights review, publisher previews, release snapshots, customer key management, and authenticated read endpoints. Prove that an approved fixture reaches a signed test pack, a pending candidate is excluded, and an unauthorized or revoked key is rejected. Coverage reports show distinct approved canonical quotes by category and territory. A production pack intended to support every single-category Diary calendar needs at least 366 eligible distinct quotes per category, including leap-year coverage.

### 3. Diary pilot

Diary verifies and loads a test pack, creates a local calendar pinned to that catalog version, and opens it offline. Test stable date assignments, Feb 29, no repeated canonical IDs, and a withdrawal notice on a previously assigned date. Preserve the user's journal snapshot and allow explicit replacement where required.

## References

- [Drive project folder](https://drive.google.com/drive/folders/1F1UjDcpOJ9n31iYtJPcqzIOeUxBM3Vkk)
- [Master Library specification](https://drive.google.com/file/d/17EEwYPEYCkFQCzUiP3QX7ywZ3BKM_Nbt/view)
- [Research intake and legal flagging workflow](https://drive.google.com/file/d/1dVp6qCRvAwXKhDFphDb-x90TTrQDLaom/view)
- [API and offline content contract](https://drive.google.com/file/d/1JKOYwa25m5Sn-7aOEbiZ62Ojher5aCCo/view)
