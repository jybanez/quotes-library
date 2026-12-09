# Paddle Live receipt endpoint

The Live receiver is HTTPS POST `https://quotes.wizaya.com/billing/webhook/`. Migration 099 installs the Live receipt table. The runtime account receives INSERT on that table, and reads the Live destination secret from the encrypted `paddle_live` server setting. It uses the destination secret alone. The receiver records a first receipt by event ID after verifying the raw signed request and a five-second timestamp window. It stores the event type, UTC occurrence time and payload SHA-256 with the receipt time. No customer payloads or subscription changes are stored or applied.

## Live dashboard smoke test

1. In the Paddle **Live** account, open **Events → Notifications**. Find or add an active **Webhook** destination at the exact HTTPS URL, including the trailing slash. For this smoke test choose **Simulation** usage and subscribe to `transaction.completed`.
2. Copy the destination's signing secret directly into Quotes **Admin → System Settings → Billing → Paddle → Live → Webhook secret** and save. Use the secret from this Live destination. Leave the Sandbox fields and checkout settings alone.
3. In **Events → Simulator**, choose a single `transaction.completed` event targeting the new destination and run it. No real payment is needed. Keep the event ID and HTTP delivery status from Paddle's result.
4. Confirm HTTP 200 in Paddle and one row for that `event_id` in `paddle_live_webhook_receipts`. Check by event ID after any retry or replay. Keep this verification distinct from the signed local fixture.

A GET returning 405 confirms routing. An unsigned POST with a missing Live secret returns 503. Once configured, invalid signatures return 401. An unavailable database also returns 503 so Paddle can retry. The Sandbox route remains `/sandbox-billing/webhook/`, with its existing configuration and storage. Live checkout and fulfillment are outside this receipt test.
