# Paddle Sandbox operator setup for task #1522

**Archived setup proposal.** The isolated HTTPS checkout and delivery rehearsal was scoped to migration 082. It is no longer required for the approved 081-only solution. These details remain as historical reference.

The project timeline and local configuration identify `quotes.wizaya.com` as the existing shared Sandbox host. No approved isolated origin was found in the available records. The configured API key returned HTTP 403 when listing Sandbox notification settings, so an operator with access should confirm whether an isolated destination already exists.

Replace `<rehearsal-host>` with the approved hostname of a test deployment backed only by disposable MySQL. The rehearsal needs the existing build with migrations 081 and 082 and `product_id_reads` enabled after the reference integrity checks.

| Setting | Value |
| --- | --- |
| Checkout origin | `https://<rehearsal-host>` |
| Checkout page and default payment link for the isolated Sandbox workspace | `https://<rehearsal-host>/sandbox-billing/` |
| Notification destination | `https://<rehearsal-host>/sandbox-billing/webhook/` |
| Notification transport | HTTPS POST with the original `Paddle-Signature` header and request body |

Subscribe the destination to these events.

- `transaction.completed`
- `subscription.activated`
- `subscription.updated`
- `subscription.canceled`
- `subscription.paused`
- `subscription.resumed`
- `subscription.past_due`

Use an isolated Sandbox workspace or an operator-approved routing arrangement that sends rehearsal traffic only to the disposable application. Leave the shared site's default payment link and notification destination unchanged. For an isolated workspace, publish a baseline plan and capture its price mapping before migrations 081 and 082. That mapping is the pre-existing cohort. Publish a second plan after migration for the new cohort.

Install the Sandbox API key, Sandbox client token, and the signing secret of the isolated destination in the rehearsal server's private credential store. Configure `checkout_origin` with the exact HTTPS origin and prepare two disposable customer accounts. Enable Sandbox checkout only on the rehearsal instance. The application key needs `transaction.read`, `transaction.write`, and `subscription.read` for checkout and reconciliation. Publishing the new product there also needs `product.read`, `product.write`, `price.read`, and `price.write`. For delivery evidence, provide `notification.read` or have the operator export the matching delivery results. The operator can provision the destination directly. Keep secret values and customer credentials out of the timeline and artifacts.

Once provisioned, send the public rehearsal origin and confirmation that the route and private credentials are ready. The developer will run one test-card checkout per cohort and capture the completed payment, Paddle-signed delivery result, replay behavior, unchanged offer/provider mapping, and effective plan, capabilities, and quota. Actual checkout and provider-delivered webhook verification remain pending.
