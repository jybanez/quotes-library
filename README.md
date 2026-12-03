# Wizaya Quotes Library

Wizaya Quotes Library is a public quotation library maintained by Wizaya Technologies Inc. Browse quotations by topic or author, follow their sources, and share links to individual quotes. [Visit Quotes Library](https://quotes.wizaya.com/)

## The Lyken Initiative

Quotes Library is a standalone, nonclinical product within the Lyken Initiative. It gives readers a place to discover and reflect on quotations with traceable attribution. Its role in the initiative is to provide editorially reviewed content. Clinical research, assessment, and safeguarding are outside the library’s scope.

The library is the planned upstream content source for Diary’s Daily Quotes feature. The library manages canonical quote IDs, source and translation evidence, rights decisions, and catalog releases. Diary will manage category preferences and fixed date-to-quote assignments locally. The planned integration uses versioned, signed content packs so a calendar can work offline, keeps existing assignments stable across catalog updates, and leaves journal entries within Diary. Category selection is based on readers’ explicit choices.

A public website release and readiness for a full Diary calendar are distinct milestones. The Diary target is at least 366 distinct eligible quotations per category so a reader can use a single category for an entire leap year.

## Editorial and publication workflow

- Record the exact wording, attribution, work, edition, source locator, and translator where applicable.
- Review the quotation and its reuse rights for the intended purpose and territory before release. Public display, attributed copying, API delivery, and offline packs have their own eligibility rules.
- Preserve review history and quote IDs so corrections and withdrawals can be tracked. Public pages publish approved attribution and source details. Internal research and reviewer records stay in the editorial workflow.

Read the [website publication workflow](docs/WEBSITE_PUBLICATION.md), [catalog release documentation](docs/CATALOG_RELEASES.md), and [public API manual](https://quotes.wizaya.com/api-manual/). Send source corrections and content concerns to [info@wizaya.com](mailto:info@wizaya.com). Include the quote’s link so the team can find it.

## Development

The app uses PHP with PDO, MySQL, and Apache. The existing deployment uses WampServer with PHP 8.3 and MySQL 8.4.

1. Clone this repository and configure Apache to serve `public/` as the document root.
2. Set up a local MySQL instance and run `php bin/migrate.php` from the project root against that instance. See [local setup and account provisioning](docs/INTAKE.md) for configuration and reviewer access.
3. Keep installation-specific credentials in the ignored `config/local.php` or in the private locations required by the relevant integration. Use local fixtures for development.

Application code lives in `app/`, HTTP routes and browser assets in `public/`, database migrations in `database/migrations/`, operator commands in `bin/`, and project documentation in `docs/`.
