# Candidate intake and manual review

Use **Sign-in** on the [Quotes Library homepage](https://quotes.wizaya.com/) to open the editorial [dashboard](https://quotes.wizaya.com/dashboard/). The app runs on WampServer Apache, PHP 8.3, and MySQL 8.4. The Apache document root is the project’s `public` directory. The app uses PHP with PDO and a dedicated, table-scoped MySQL account. Configuration and migrations are outside the document root.

## Local setup and account provisioning

From the project directory, run `bin/migrate.php` with WampServer PHP. The script applies pending migrations, seeds the eight categories, and creates the application database account and ignored local configuration on first run. The script uses the local MySQL administrator. Set `QUOTES_DB_ADMIN` and `QUOTES_DB_ADMIN_PASSWORD` in the process environment if this installation uses different administrator credentials. The application database account cannot edit or delete saved review events.

Provision a reviewer using `bin/provision-account.php <email> reviewer` with a password on standard input. In PowerShell, for example:

```powershell
$quotesPhp = 'C:/wamp64/bin/php/php8.3.28/php.exe'
$quotesInitialPassword = Read-Host 'Initial reviewer password' -MaskInput
try {
    $quotesInitialPassword | & $quotesPhp bin/provision-account.php 'reviewer@example.test' reviewer
} finally {
    Remove-Variable quotesInitialPassword
}
```

Use the reviewer’s real email and provide the initial password through an authorized channel. The pilot uses operator provisioning and has no self-registration.

## Intake workflow

Upload one file at a time from [Annual Candidate Catalogs](https://drive.google.com/drive/folders/1kE3irQHqOrimG50clE8Vz6CUj8wNlMrD). The [research QA record](https://drive.google.com/file/d/1_h99xEHCUwWAJOzO1jaYJotZ2vfGmkPv/view) identifies the eight authoritative files. Their filenames follow `Quotes_<category>_366_Candidates.md`. The prior discovery, pilot, and legal-flag files are outside this import.

Open **Catalog import**, select a Markdown file, and choose **Start Upload** to preview its mapping and row results. **Confirm import** saves the valid new rows and an import report. The batch records who ran it, the category, filename, SHA-256, and row outcomes. Candidate IDs such as `HOPE-001` identify catalog records. The upstream dataset record ID and original author label are retained separately. Repeating an identical candidate skips it. If an existing candidate ID is reused with different wording or provenance, the import reports a row error.

Open a candidate from **Review queue**. Select or enter an author and work, add the edition and exact locator, and record the evidence and reason. A verified decision requires a resolved attribution, a work, an edition, an exact location, and an evidence note. **Audit history** displays earlier decisions and their evidence. Use **New candidate** for later manual entry. Imported and manually entered quotes start as internal candidates.

The app ships the standalone JS and CSS from the [pinned Helpers build](https://github.com/jybanez/helpers.pbb.ph/blob/70a47854997fed0526a43e02bed8c416755621af/docs/ui-bundle-standalone.md) and uses its login preset, navbar, tabs, remote grid, uploader, drawer, and notifications.

## Task 513 LAN verification

Verified on 23 November 2026 against the WampServer HTTPS site with Edge and its same-origin requests.

| Case | Observed result |
| --- | --- |
| Migrations | Both migrations applied. A second run had no pending migrations. PHP and JavaScript syntax checks passed. |
| Research catalog preview | All eight original files parsed. Each showed 366 ready, 0 skipped and 0 invalid, for 2,928 total. The files were previewed without committing the catalog rows. |
| First fixture import | 1 imported, 0 skipped, 1 invalid. The report persisted the row error for the missing dataset record ID. The valid row preserved the candidate ID, category, dataset record ID and author label. |
| Repeated fixture import | 0 imported, 1 skipped, 1 invalid. One candidate row remained for the ID. |
| Review and audit | Linked an author and work and saved a verified decision with evidence. A later disputed decision retained both history entries and the original evidence. A stale review submission returned HTTP 409. Publication status remained internal. |
| Manual entry | Created a candidate from the browser and found it in the review queue. |
| Access controls | Anonymous queue and import requests returned HTTP 401. Customer queue, import, and review requests returned HTTP 403. A reviewer write without the session token returned HTTP 403. |

Test accounts and fixture rows were removed after verification.
