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

## Example test with a disposable database

The [customer API entitlement test](../tests/customer-api-entitlement.php) creates and removes a temporary schema and starts a loopback PHP HTTP server. Use a PHP CLI with PDO MySQL, cURL, OpenSSL, and OPcache. The PHP process must be able to write to the system temporary directory and start the fixture server. If OpenSSL cannot find its configuration on WampServer, set OPENSSL_CONF to the openssl.cnf shipped with the selected PHP installation.

In the same shell, set `QUOTES_TEST_DSN` to a dedicated MySQL test server, for example `mysql:host=127.0.0.1;port=3307;charset=utf8mb4` if your test instance listens on port 3307. Set `QUOTES_TEST_DB_USER` and `QUOTES_TEST_DB_PASSWORD` for a test account that can create, populate, and drop the fixture schema. Run from the repository root.

```sh
php tests/customer-api-entitlement.php
```
