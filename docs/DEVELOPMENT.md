# Development notes

The repository contains PHP application code, SQL/PHP migrations, JavaScript assets and PHP/JavaScript tests. The [documented setup](INTAKE.md#local-setup-and-account-provisioning) uses WampServer with Apache, PHP 8.3, and MySQL 8.4. Confirm the environment requirements with the maintainer.

## Setup checklist

1. Use an isolated development checkout and database, never production credentials or member data.
2. Configure a PHP-capable server with `public/` as document root and required routing. See [member profiles](MEMBER_PROFILES.md) and the [website publication guide](WEBSITE_PUBLICATION.md). The [historical public library prototype](PUBLIC_LIBRARY.md) describes the earlier fixture.
3. Obtain authorized local configuration and database permissions. Keep credentials and private storage outside the public document root.
4. Use the [existing migration procedure](INTAKE.md#local-setup-and-account-provisioning) for the isolated database. Review the [migration runner](../bin/migrate.php) and [migration files](../database/migrations/) first.
5. Configure optional services (Google sign-in, Paddle sandbox, media storage) as needed.
6. Inspect the relevant scripts in `tests/` and run them against the intended test environment. Do not run billing, publication or maintenance operations against production for local testing.

A reproducible installation sequence and minimum supported runtime versions still require validation in a clean environment.

## QuickTime video uploads

Set `QUOTES_FFMPEG_PATH` in the web PHP process environment, or have the private `config/local-ffmpeg.php` return the absolute executable path. Use a maintained FFmpeg build with MOV demuxing, H.264 and HEVC decoding, and libx264 and AAC encoding. PHP needs `proc_open` and a private writable temporary directory. Allow at least 60 seconds for the upload request so the converter can enforce its 45-second deadline. Verify with a small MOV through the web upload endpoint. The endpoint limits both the upload and the stored MP4 to 32 MB.

## Example test with a disposable database

The [ordered-contributor rollback test](../tests/ordered-work-contributors-fixture.php) verifies that removing a work's contributor mapping restores its prior attribution during a transaction. The test rolls the transaction back to preserve the active fixture.

Use a PHP CLI with PDO MySQL and a disposable MySQL schema named `rc1658` on loopback port `18536`. Apply all migrations and point the isolated checkout's `config/local.php` to that schema using a test account with permission to read and write fixture rows. Seed the empty schema once as described in the [ordered-work fixture setup](ordered-work-contributors.md#fixtures).

Run from the repository root. This CLI check requires no web server or browser.

```sh
php tests/ordered-work-contributors-fixture.php --verify-rollback
```
