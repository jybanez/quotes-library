# Customer API v1

Syndicatum task 517 delivers the API-key portal and the read-only production catalog API. Diary client integration is separate.

<!-- customer-manual:start -->

## Key lifecycle

Sign in with an active Pro customer account that includes API access. Choose Get an API key at the top of this manual or open API Keys from the Developer menu. If your signed-in account lacks API access, the manual shows View Pro plan.

In API Keys, choose Create API key and enter a label of up to 100 characters. The expiry date is optional and must be today or later in UTC. The portal shows the complete key once. Save it in the calling server’s secret store before closing the confirmation. The table shows only your keys, with each key’s label, prefix, status, dates and per-minute limit.

For rotation, create a new key and switch the caller to it. In the portal, identify the old key by its prefix, select Revoke, then Confirm revoke. An otherwise valid old key continues to work while the account is on Pro and the key is active. Revocation takes effect on the next request. An expiry date runs through the end of that UTC day, and the key is rejected once the customer account becomes inactive.

Send the complete key in the `Authorization: Bearer <key>` header over HTTPS. Dashboard sign-in is used to manage keys. API requests authenticate with the bearer key.

Every request to a supported route checks the current plan of the account that owns the key. After a downgrade to Plus or Free, an existing valid key receives HTTP 403 on the next request. A downgrade preserves key records and does not consume the key’s request quota. Returning to Pro restores access for otherwise valid keys.

## Routes

Use `https://quotes.wizaya.com/v1/index.php` followed by one of the paths below. Keep `index.php` in the URL. Every route requires `GET`, a bearer key, and the query parameters `country`, `language`, and `use`. Use a recognized ISO 3166-1 alpha-2 country such as `PH`, a catalog language such as `en` or `en-US`, and either `diary_offline_pack` or `diary_share_card`. Country codes are normalized to uppercase and language tags to lowercase.

| Path after `/v1/index.php` | Response |
| --- | --- |
| `/categories` | JSON with `release_id`, `catalog_version`, `scope` and `categories`. Each category has `id`, `label` and `eligible_count` from the latest production release for the scope. |
| `/quotes/{quote_id}` | JSON with `release_id`, `catalog_version`, `scope` and `quote`, the snapshot from the latest release. Use a positive numeric quote ID from the pack. An applicable notice for a previously released quote returns HTTP 410. |
| `/releases/latest` | The latest production release’s signed manifest, with its original bytes. |
| `/releases/{release_id}/pack` | The immutable JSON pack for that production release and exact scope. Use the 32-character lowercase hexadecimal release ID from a verified manifest. |
| `/revocations` | A signed JSON feed for the exact production scope. The optional `since` query parameter is a nonnegative integer of up to 18 digits and defaults to zero. |

The API serves published production releases for the exact country, language and use. Quotes visible on the website are published separately, so website availability does not imply API availability. Production packs require at least 366 eligible quotes per category at release time. A scope without a production release returns HTTP 404 for valid requests. A missing quote also returns 404 unless an applicable catalog notice exists. Sandbox releases and events are excluded.

An HTTP 410 response includes `quote_id`, `scope`, `status`, `notice`, `effective_at` and `sequence`. The status is `withdrawn`, `restricted` or `corrected`. The response contains no quote text. Previously issued packs remain verifiable, so apply newer notices from the signed feed.

The feed returns up to 200 events per page. Verify the envelope and use the signed `next_since` for the next request. If `has_more` is true, continue paging. Save the last applied cursor for the exact scope even when that page is the last one. A cursor ahead of that scope’s watermark returns HTTP 422.

The default rate limit is 60 requests per key per fixed UTC minute. Authenticated requests to supported routes count against the key’s own limit, including requests that return 404 or 422. `X-RateLimit-Limit`, `X-RateLimit-Remaining`, and `X-RateLimit-Reset` report the limit, remaining requests and reset time as Unix seconds, respectively. A 429 response includes `Retry-After` in seconds.

| Code | Meaning |
| --- | --- |
| 200 | Successful read or artifact download. |
| 401 | Bearer key missing, invalid, expired, revoked or owned by an inactive account. The response includes `WWW-Authenticate: Bearer`. |
| 403 | HTTPS is required, or the account that owns the valid key does not currently have Pro. |
| 404 | Unknown route, malformed ID in a path, or unavailable production resource for the selected scope. |
| 405 | Method other than GET on a supported route. The response includes `Allow: GET`. |
| 410 | Applicable catalog notice for previously published quote metadata. |
| 422 | Invalid scope or cursor, or a quote ID that matches the path shape but exceeds the supported integer range. |
| 429 | The key’s current minute is exhausted. |
| 500 | The service could not complete the request. |
| 503 | The API is paused for maintenance. The response includes `Retry-After`. |

## Examples

These PowerShell commands assume `QUOTES_API_KEY` is supplied through the calling server’s secret store and the example scope has a production release. Save the verifier below as `verify-quotes.cjs` and place it next to the trusted public key before running the commands.

```powershell
$quotesApi = 'https://quotes.wizaya.com/v1/index.php'
$quotesScope = 'country=PH&language=en&use=diary_offline_pack'
$quotesHeaders = @{ Authorization = "Bearer $env:QUOTES_API_KEY" }

Invoke-RestMethod -Uri "$quotesApi/categories?$quotesScope" -Headers $quotesHeaders
Invoke-WebRequest -UseBasicParsing -Uri "$quotesApi/releases/latest?$quotesScope" -Headers $quotesHeaders -OutFile manifest.json
$quotesRelease = node verify-quotes.cjs --manifest-only
if ($LASTEXITCODE -ne 0) { throw 'Manifest verification failed.' }
Invoke-WebRequest -UseBasicParsing -Uri "$quotesApi/releases/$quotesRelease/pack?$quotesScope" -Headers $quotesHeaders -OutFile pack.json
Invoke-WebRequest -UseBasicParsing -Uri "$quotesApi/revocations?$quotesScope&since=0" -Headers $quotesHeaders -OutFile revocations.json
node verify-quotes.cjs
if ($LASTEXITCODE -ne 0) { throw 'Download verification failed.' }

$quotesPack = Get-Content -Raw -Encoding UTF8 pack.json | ConvertFrom-Json
$quotesId = $quotesPack.quotes[0].quote_id
Invoke-RestMethod -Uri "$quotesApi/quotes/${quotesId}?$quotesScope" -Headers $quotesHeaders
```

## Verify signed downloads

Obtain the trusted Quotes public key through a separate trusted channel and save it as `trusted-public.pem`. Keep the manifest, pack, and revocation feed bytes as downloaded. The manifest and feed each use an RS256 envelope. Verify the Base64-decoded payload bytes before trusting the metadata, then compare the pack SHA-256 against the signed manifest.

Save the following as `verify-quotes.cjs`. Run it beside the downloaded files. Use `--manifest-only` to verify the manifest and print the release ID before requesting the pack. Adjust the expected scope in the script and the PowerShell commands together.

```javascript
const fs = require('node:fs');
const { createHash, createPublicKey, verify } = require('node:crypto');
const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const key = createPublicKey(fs.readFileSync('trusted-public.pem'));
const keyId = hash(key.export({ type: 'spki', format: 'pem' }));
const scope = { country: 'PH', language: 'en', use: 'diary_offline_pack' };

function readSigned(file, type) {
    const envelope = JSON.parse(fs.readFileSync(file));
    const bytes = Buffer.from(envelope.payload, 'base64');
    const signature = Buffer.from(envelope.signature, 'base64');
    if (envelope.algorithm !== 'RS256' || !verify('sha256', bytes, key, signature)) {
        throw new Error('Signature verification failed for ' + file);
    }
    const data = JSON.parse(bytes);
    if (data.signature_key_id !== keyId || data.schema_version !== 1
        || data.type !== type || data.environment !== 'production'
        || Object.keys(scope).some(name => data.scope?.[name] !== scope[name])) {
        throw new Error('Unexpected artifact metadata in ' + file);
    }
    return data;
}

const manifest = readSigned('manifest.json', 'quotes.release.manifest');
if (!/^[0-9a-f]{32}$/.test(manifest.release_id)) throw new Error('Invalid release ID');
if (process.argv.includes('--manifest-only')) {
    console.log(manifest.release_id);
    process.exit(0);
}
const pack = fs.readFileSync('pack.json');
if (hash(pack) !== manifest.content_sha256) throw new Error('Pack checksum mismatch');

const feed = readSigned('revocations.json', 'quotes.revocations');
console.log('Verified release', manifest.release_id, 'and feed cursor', feed.next_since);
```

Use the signed revocation feed for newer corrections, restrictions, and withdrawals. Track the last applied cursor for each scope and keep the downloaded release available for offline verification.

<!-- customer-manual:end -->

## Verification

Run `php tests/customer-api-entitlement.php` with `QUOTES_TEST_DSN` pointing to a MySQL test server where the test account can create and remove its own database. Set `QUOTES_TEST_DB_USER` and `QUOTES_TEST_DB_PASSWORD` as needed. The test uses a disposable catalog and key set to check all five routes, including plan changes between requests with OPcache enabled.

| Check | Result |
| --- | --- |
| WampServer deployment | Migration `006_customer_api.php` applied and reran cleanly. After the Apache service denied a reload for extension-free routing, the original vhost file was restored. The deployed PHP path-info routes worked on the existing LAN host. |
| Live LAN | Edge created and revoked a disposable customer key. A valid key authenticated, and the selected scope returned 404 for catalog, quote, manifest and revocations because no production content was published. The revoked key immediately returned 401. The bearer did not appear in the checked Apache access or error logs. |
| Key lifecycle | The isolated HTTPS test verified the stored digest, one-time reveal, overlapping rotation, owner-only metadata, cross-account revoke denial, audit events, and immediate expiry and account-deactivation enforcement. A limited fixture key returned 429 and reset independently of another key. |
| Production reads | A separate database and signing key exercised a production-format fixture with exactly 366 eligible quotes per category. Sandbox releases, sandbox events, internal candidates and out-of-scope content stayed out of customer responses. Withdrawal metadata returned 410 and preserved the bytes of the issued pack. |
| Offline integrity | The downloaded manifest and pack verified together. The downloaded signed revocation feed verified independently. A cursor returned only later events and rejected a value ahead of the watermark. |
| Live data integrity | The original live table digests matched the baseline. All 2,928 original candidates remained internal. The isolated database, signing key and temporary customer records were removed. |
