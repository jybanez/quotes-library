# Catalog snapshots and signed offline artifacts

Syndicatum task 516 adds private publisher operations for signed releases and scoped catalog events to the [Quotes back office](https://quotes.wizaya.com/). Customer authentication, public read endpoints and Diary integration are separate work.

## Publisher workflow

1. Sign in as a publisher, choose country, language and distribution use, and run the preview.
2. Under **Catalog releases**, choose **Create signed release** and confirm. The server re-evaluates the same eligibility rules as the preview in a consistent MySQL snapshot. Production requires at least 366 distinct eligible canonical quotes in each category for the selected scope.
3. Download **Pack** and **Manifest** from the resulting release. The pack contains approved canonical IDs, quote wording, attribution, work, edition, exact locator, translator and categories. It excludes private source and rights evidence, and internal decision notes.
4. To record a correction, restriction or withdrawal, enter the quote number from a release in the selected scope. Provide the internal reason and a separate client-facing notice, then confirm. The private audit list records who acted and when. **Download signed revocation feed** exports the first page for the selected scope.

The release, member snapshots and signed artifacts commit in one transaction. A repeated request with the same publisher and request ID returns the original release. A signing failure commits no release. The application database account can read and insert release, snapshot and catalog event rows.

Events take effect immediately in UTC. A restriction or withdrawal blocks later releases in that scope. A correction blocks the current source revision until a newer revision passes source, editorial and rights review. The previous pack and manifest remain unchanged. Revocation feeds include the event sequence, quote ID, status, effective time and notice. Internal reasons and actor details stay in the back office.

## Offline verification

The manifest and revocation feed use an RS256 envelope. The JSON envelope contains `algorithm`, a Base64-encoded UTF-8 JSON `payload`, and a Base64-encoded `signature`. Verify the exact decoded payload bytes with the trusted public key. The signed manifest includes the release ID, schema and catalog versions, scope, environment, total quote count, counts by category, SHA-256 of the exact pack bytes, signing key ID, and scope’s revocation sequence. Catalog versions increase within the database. The pack signature is detached through the signed manifest and its content hash.

The private key is stored outside WampServer’s shared document root in the protected Quotes signing directory. On the WampServer host, use the following commands to export the public key and verify downloaded files. Distribute the public key separately through a trusted channel.

```powershell
$quotesPhp = 'C:/wamp64/bin/php/php8.3.28/php.exe'
& $quotesPhp bin/catalog-key.php public | Set-Content -Encoding ascii trusted-public.pem
& $quotesPhp bin/verify-catalog.php release trusted-public.pem manifest.json pack.json
& $quotesPhp bin/verify-catalog.php revocations trusted-public.pem feed.json
```

The verifier exits nonzero if the signature, key ID, artifact type or pack digest does not match. Keep earlier public keys available for previously issued artifacts. The signing key is provisioned with `bin/catalog-key.php init` into an existing protected directory, and the command refuses to replace an existing key. For key generation, set `OPENSSL_CONF` to the WampServer Apache `conf/openssl.cnf` file.

The private feed supports a `since` parameter for the exact country, language and use. Start from zero or the sequence recorded in the manifest for that scope. A feed page contains at most 200 records. If `has_more` is true, request the next page with the signed `next_since` value. Check signature, expected scope and environment before applying events. Revocation sequence numbers can skip values because the global sequence includes events in other scopes.

The initial manifest keeps `min_client_version` unset and `license_notice_bundle` empty pending client and publishing policy. The rights decisions currently store their basis as private text, so the pack does not export it as a public basis code.

## Verification

| Check | Result |
| --- | --- |
| Migration | `005_catalog_releases.sql` applied on WampServer. A second run applied no new migrations. PHP and JavaScript syntax checks passed. |
| Live LAN | Publisher sign-in and preview worked over LAN HTTPS. The production coverage gate blocked a pack with 0 eligible of 2,928. The production signed feed verified with its own public key. |
| Isolated HTTPS fixture | A separate database and signing key produced a pack with two eligible canonical quotes. The snapshot preserved attribution, source details and category membership. Pending, expired, restricted, duplicate and out-of-scope fixtures were excluded. |
| Atomicity and immutability | A repeated submission produced one release. Removing the sandbox key caused a new request to fail without a release. The service account was denied an artifact update. The original pack and manifest downloaded byte-for-byte unchanged after a withdrawal. |
| Revocations | A withdrawal appeared in the signed feed and removed the quote from the next pack. A later correction and incremental feed kept the event sequence ordered. A feed for another country omitted these events. |
| Offline verification | After HTTPS stopped, the original pack and feed verified. Changed pack bytes, changed manifest data, and verification with another trusted key all failed. |
| Live data | The original table digests matched the 2,928-candidate baseline. There are no production releases or events from the tests. |
