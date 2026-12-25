# Testing

```bash
cd backend && php vendor/bin/phpunit          # needs PostgreSQL with a khurana_test database
cd frontend && npm run typecheck && npm run build
cd frontend && npx playwright install chromium && npm run e2e
```

The browser tests need the API and website running with fresh sample data. Set `API_PER_MINUTE=5000` in `backend/.env` first, because every test comes from one address. They place orders, so never point them at the live site.

| Suite | Covers |
|---|---|
| `NumTest` | Exact money, GST split, GSTIN check character, size spellings |
| `AuthTest` | Sign-up, codes, rate limits, blocked accounts, role limits, staff cannot raise their own power |
| `CatalogueTest` | Variations, search in three languages, drafts, scheduling, hidden categories, images, import |
| `PricingTest` | Wholesale privacy, minimums, volume steps, negotiated prices, promotions, units, coupons |
| `CheckoutTest` | Totals, stock holds, repeated submission, changed prices, credit, bulk order, quotations |
| `PaymentTest` | Forged and repeated notices, failed and late payments, refunds. Razorpay is simulated. |
| `OrderLifecycleTest` | Part dispatch, returns, cancellation, invoices, every report and export |
| `InventoryTest` | Ledger, limits enforced by the database, purchase orders, stock counts |
| `ConcurrencyTest` | Real parallel processes: 12 shoppers for 5 sheets, double clicks, the last coupon |
| `frontend/e2e` | Guest purchase, dealer prices, Hindi and Punjabi, every admin screen, order to delivery, publishing a product |

**Not covered:** the real Razorpay window, real email and WhatsApp delivery, Docker, load testing, and an independent security review.
