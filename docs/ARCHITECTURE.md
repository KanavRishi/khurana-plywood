# Architecture and business rules

## Shape of the system

```
Browser ── HTTPS ── Caddy ─┬─ /api, /storage ── Laravel API ── PostgreSQL
                           └─ everything else ─ Next.js            └── Redis (sessions, cache, queue)
                                                   └── reads the API to render pages
Queue worker: email, WhatsApp      Scheduler: expire unpaid orders, reorder email, cleanup
```

One Laravel application split by business area, not microservices. Each area in `backend/app/Domain` owns its rules, and controllers only validate and present.

| Area | Class | Owns |
|---|---|---|
| Pricing | `PricingService`, `CouponService` | Every selling price. Nothing else computes one. |
| Inventory | `InventoryService` | Every stock write, with its lock and ledger entry |
| Cart, Orders | `CartService`, `CheckoutService`, `OrderWorkflow` | Totals, placing an order, every status change |
| Payments | `PaymentService`, `RazorpayClient` | Money in and out |
| Purchasing | `PurchasingService` | Purchase orders, goods received, average cost |
| Reports | `ReportService` | Dashboard, reports, reorder advice |

## Choices that differ from the brief

| Choice | Reason |
|---|---|
| Laravel 13, not 12 | Laravel 12 stops receiving security fixes in early 2027 |
| PostgreSQL only, not MySQL | The design relies on check constraints, triggers and trigram search |
| Session cookies, not API tokens | The shop and API share one address. The cookie cannot be read by scripts, and CSRF protection applies. |
| Drawn material samples | No photographs were supplied. An uploaded photo replaces the drawing everywhere. |
| No testimonials section until there are real reviews | Invented reviews would mislead customers. Approved reviews appear automatically. |

## Rules decided for you

Check these with the owner. Each is in one place in the code.

**Prices and tax**
- Retail, wholesale, MRP and dealer prices **include GST**. Purchase cost is **before GST**, because input tax is claimed back.
- Promotions, volume discounts and a customer's standing discount do not add up: the best single one applies. A coupon comes off afterwards.
- An approved business gets the wholesale price once it buys the wholesale minimum of that size. Below that it pays retail.
- A dealer's negotiated price applies if it is lower than the wholesale price after discounts.
- Same state as the shop: CGST and SGST. Different state: IGST. Delivery is taxed at the rate in Settings.
- HSN codes and the 18% rate in the sample data are examples. **Have an accountant confirm them.**

**Stock**
- Quantities are kept in the product's base unit. A 25 kg box of nails is 25 kg of stock.
- Placing an order holds stock. Dispatching removes it. Cancelling releases it.
- Online orders hold stock for 30 minutes (adjustable). If payment arrives later, the order goes through if stock remains; otherwise it is flagged for a refund.
- Cost is a moving weighted average, updated with each goods receipt.

**Orders**
- `payment_processing` or `pending` → `confirmed` → `processing` → `packed` → `ready_for_dispatch` → `shipped` → `out_for_delivery` → `delivered`. Steps between confirmed and shipped can be skipped.
- An order becomes `shipped` when its last item leaves. Part dispatch is allowed.
- Customers can cancel until preparation starts. Staff can cancel until goods leave.
- A sale counts in reports from confirmation, net of returned goods, and not at all if cancelled.
- Product names, prices, tax and cost are copied into the order, so old invoices never change.

**Credit**
- Unpaid credit orders count against the limit. An overdue bill blocks new credit orders, but not other payment methods.

## Preventing overselling and double charging

- `InventoryService` locks stock rows in a fixed order before reading them, so two orders cannot take the last sheet or deadlock.
- The database refuses negative stock and reservations above stock, whatever the code does.
- Checkout carries a one-time key. A second click returns the first order.
- Checkout recalculates everything and stops if the total differs from what the customer saw.
- A payment counts only after its signature is verified and Razorpay confirms the amount. Each webhook event and payment ID can be recorded once.
- Refunds are set aside under a lock before Razorpay is called.

## Languages

- `/hi/...` and `/pa/...` serve the same pages in Hindi and Punjabi, with `hreflang` links for search engines (`frontend/proxy.ts`).
- Interface text: `frontend/lib/i18n.ts`, one line per phrase. Emails: `backend/lang`.
- Catalogue text is stored with each record and edited in the admin panel. Missing translations fall back to English.
- To add a language: add it in `i18n.ts`, `proxy.ts`, `config/shop.php` and `backend/lang`.

## Security

- Passwords are hashed, sessions encrypted, and sign-in, codes and forms rate-limited.
- One-time codes last 10 minutes and stop working after five wrong tries.
- Every admin route checks a permission on the server. Hiding a menu item is only a convenience.
- Staff cannot give a role, or edit a person, with more power than their own.
- Wholesale prices and costs are left out of the response for anyone not entitled to them.
- Uploaded pictures are re-encoded. Quotation files are private and only ever downloaded.
- The stock ledger cannot be edited or deleted, even with direct database updates.

## Room to grow

- **More locations:** stock is already per location. Add one in the admin panel.
- **AI features:** `sales_lines` (one clean definition of a sale), `inventory_movements` and `search_logs` are the data that forecasting, search or an assistant would need. No AI service is used now.
