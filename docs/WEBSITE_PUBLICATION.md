# Website quote publication

## Owner-approved website release

The public website also reads recorded owner approvals and website publication events for the reconciled register. These release records carry the exact approved display text, qualified attribution, source, and decision provenance. They are available to signed-out visitors without a territory map. Explicit public-display restrictions, expiry, withdrawals, and unlisting still suppress delivery. Staff research, the customer API, and signed packs retain their own rules.

The release operator uses the audited owner publication command and the pinned register. Publisher Dashboard shows the number of live owner-approved quotes alongside territory review. See [Batch 08 owner rollout](BATCH_08_OWNER_ROLLOUT.md).

## Territory review workflow

Open the [Dashboard](https://quotes.wizaya.com/dashboard/) with an active Publisher account. In **Website publication**, choose a supported territory and select **Check website eligibility**. Filter or search the result by candidate ID, quote text or author. The table shows display eligibility, the current listing state, and the next step for each blocker. Use **Eligible to publish** to find quotes that meet all approval and rights requirements. Use **All quotes** to see the reviewer steps when nothing is eligible.

1. Eligible quotes offer **Publish to website**. Confirm the quote and territory in the Helper dialog.
2. Use **Unlist** on a listed or withheld entry and record the reason. This reason remains in the publication audit.
3. For a quote withheld after a new source review, complete the current editorial and territory review before publishing again.

The website uses its own listing and audit records. A publish or unlist records the actor, quote, source review version, territory and UTC time. An exact retry returns the original event. Concurrent changes to the listing or source review require a refresh. Source and editorial review and explicit territory rights grants continue through the reviewer workflow.

## Territory and delivery

The supported website scope is Philippines (PH), English. The server uses the direct peer address in Apache's `REMOTE_ADDR`. It matches exact IPv4 or IPv6 addresses against an operator-maintained PHP map in `C:/wamp64/private/quotes/website-territories.php`. The map is outside the document root. Each address must be independently verified as a direct connection from the permitted territory. Shared, forwarded, or geographically indeterminate connections must remain unmapped. Keep Apache's peer address free of untrusted forwarding-header rewrites.

With normal territory mapping, an indeterminate peer has no access to territory listings. Request headers, query parameters, and account roles cannot establish a territory. Removing the mapping file suspends territory listings.

### Temporary development setting

Owner decision #18090 authorizes the current development deployment to treat all public website connections as PH, including signed-out visitors. The operator enables this by creating `C:/wamp64/private/quotes/website-development-ph.enabled` outside the document root. Rename the file to `website-development-ph.disabled` or remove it to restore direct-peer mapping on the next request. The operator's peer map can stay in place when toggling the setting. The development setting still requires the applicable content and portrait clearances, research and preview access, and release checks for the customer API and signed packs.

Public pages independently recheck the listing, source and attribution, editorial approval and the latest eligible website display rights for the request's territory. An explicit unlisting or withdrawal retains a 410 notice for that territory. Other unavailable quotes return 404. The public Copy quote shortcut copies the displayed quote with attribution and rechecks public display eligibility when used. The research and fictional preview catalogs use their respective access controls. The customer API and Diary releases use their separate publication workflow.

## Social preview images

Every quote page visible to a public request advertises the same 1200 × 630 JPEG in its Open Graph and X metadata. The image uses the published quote and displayed attribution over its primary category scene. This includes owner-approved display wording.

The image route applies the same public publication and visibility rules as the quote page before serving a private cached render. Changes to the displayed text, attribution, or scene refresh the versioned URL. Superseded or unavailable card URLs return 404. Social platforms cache previews independently. The WampServer renderer uses PHP GD with FreeType and WebP support, plus Windows Georgia and Segoe UI fonts.

The original territory workflow was verified with fictional quotes in an isolated database.
