# Paddle discount campaign operations

## Schedule public campaigns

- Enter the campaign start and optional expiry in UTC in **Admin → Discounts**. Saving a future public campaign creates a Quotes campaign only.
- Saving a campaign or its targeting syncs the discount to the mode selected in **Admin → System Settings → Billing**. At or after a public campaign's start, save it or use **Sync Sandbox** or **Sync Live**, according to the selected mode. Only distribute the code once the mapping shows **Verified**.
- Leave future public codes disabled or absent in Paddle. Paddle supports expiry but does not schedule a future enable time. Public codes enabled directly in the Paddle dashboard can bypass the Quotes schedule.
- Public redemption counts come from Paddle when the mapping is verified again. Paddle can admit overlapping checkouts above a public usage limit. Use a restricted Quotes campaign if the limit must include in-flight reservations.
- Restricted campaigns use the Quotes start time at reservation and keep public Paddle checkout redemption disabled. Saving requires the selected environment's Paddle discount permissions. The Checkout toggle controls customer checkout separately.
- A failed sync leaves the saved Quotes campaign available for review. If Paddle creation is unconfirmed, find the existing discount in the correct Paddle dashboard and verify its ID before retrying. Quotes reserves the creation locally to avoid issuing a second request after a timeout.

## Recover abandoned or ambiguous reservations

Quotes reserves capacity before it asks Paddle to create a discounted checkout. A confirmed local transaction can be reused for the same member and offer. An unconfirmed provider request leaves the reservation held, even if its local `transaction_id` is empty. This prevents a retry from issuing another discounted draft.

1. Read the outstanding reservation for the affected campaign, mode, and member in the production database or the appropriate isolated fixture. Use the reference and provider customer for the investigation. Treat these as operational identifiers and avoid posting them in public evidence.

   ```sql
   SELECT environment, reference, transaction_id, provider_customer, discount_id,
          provider_price, state
   FROM discount_campaign_redemptions
   WHERE campaign_id = ? AND environment = ? AND user_id = ? AND state = 'reserved';
   ```

2. In that Paddle environment, inspect the recorded transaction. If the local ID is empty, inspect that customer’s recent API-created transactions and look for the exact `custom_data.quotes_discount` reference. Check the customer, discount, and price. Discovery returning no result is inconclusive after a timeout. Keep the reservation held and escalate for provider-side reconciliation if there is no exact match.
3. If payment is in progress or the transaction completed, keep the reservation held while payment settles. Let the verified completion event reconcile the payment. If the normal event cannot bind to the checkout, escalate with the provider record and the Quotes reservation reference.
4. For an abandoned unpaid draft, cancel only the identified test or customer transaction under the applicable billing authorization. Wait for Paddle to confirm a terminal `canceled` state. In the normal customer flow, replacing a bound checkout also verifies cancellation before releasing the reservation.
5. For one-off Sandbox recovery, use the job below from the deployed repository. The first invocation checks the provider transaction without writing. The second releases the exact reservation only if the canceled transaction is unpaid, has no subscription, and matches the reservation’s reference, mode, customer, discount, price, and recorded transaction ID when present. The tool cannot cancel, charge, or refund a Paddle transaction.

   ```text
   php bin/reconcile-discount-reservation.php sandbox <reservation-reference> <transaction-id>
   php bin/reconcile-discount-reservation.php sandbox <reservation-reference> <transaction-id> --apply
   ```

   The Live invocation supports read-only verification. Escalate any Live release for separate review. Leave an unmatched reservation held rather than deleting history or reusing capacity based on elapsed time alone.
