# Payments and WhatsApp

## Razorpay

Until keys are set, "Pay online" is hidden and customers use cash on delivery, bank transfer or credit.

1. Create a Razorpay account and stay in **Test mode**.
2. Account & Settings → API keys: generate a key.
3. Webhooks: add `https://YOUR-DOMAIN/api/v1/payments/razorpay/webhook` with a secret you make up. Select `payment.captured`, `payment.failed`, `order.paid`, `refund.processed`, `refund.failed`.
4. Set `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` on the server and restart. For local webhooks you need a tunnel.
5. Admin → Shop settings → Connected services should show "Connected in test mode".

**Try before going live**, using the test cards and UPI IDs in Razorpay's documentation:
- a successful payment
- a failed payment, then a retry
- closing the window, then paying from the order page
- closing the browser right after paying (the webhook should confirm the order)
- a part refund and a full refund

Then swap in live keys, create a live webhook, and make one small real payment and refund.

UPI, cards, net banking and wallets are switched on in the Razorpay dashboard, not here.

## WhatsApp

**Chat buttons** need only a number in Admin → Shop settings.

**Automatic order messages** use Meta's WhatsApp Cloud API:
1. Set up WhatsApp Business in Meta for Developers.
2. Get a template approved, named `order_update`, in English (`en`), Hindi (`hi`) and Punjabi (`pa`), with three values: customer name, order number, status.
3. Set `WHATSAPP_TOKEN` (a permanent system-user token) and `WHATSAPP_PHONE_NUMBER_ID`.

Meta charges per message and requires the customer's consent.
