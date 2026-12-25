# What is done and what is not

## Working and tested

**Shop:** homepage, categories, search with suggestions and spelling help, filters, product pages with size comparison, cart, save for later, coupons, wishlist, guest and account checkout, separate billing address, GSTIN, pickup, order tracking, cancellation, returns, reviews from real buyers, recently viewed, related products, quotation requests with file upload, English, Hindi and Punjabi.

**Wholesale:** registration, approval, wholesale and negotiated prices, minimums, volume discounts, credit limits and due dates, bulk order by file or pasted list, quotations that turn into orders.

**Admin:** dashboard, 14 reports with Excel, CSV and PDF, reorder advice, products with variations, categories, attributes, price and stock import, stock with a permanent history, orders with part dispatch, payments, refunds, returns, customers, suppliers, purchase orders, goods received, price lists, promotions, coupons, banners, staff, roles, activity log, settings.

## Built, but needs your accounts to test for real

| Feature | Needs | Tested so far |
|---|---|---|
| Online payment and refunds | Razorpay test keys | Against a simulated Razorpay |
| Email | An SMTP account | Emails are produced and written to a file |
| WhatsApp order messages | Meta account and approved templates | Not tested |
| Docker deployment and backups | A server | Files written, not run |

## Needs content from you

- Product photographs, real products, prices and stock.
- Business details: legal name, GSTIN, state, full address, phone.
- Privacy, terms, delivery and return policies. **There are no policy pages yet.** You need them before launch, and Razorpay asks for them.
- HSN codes and GST rates confirmed by an accountant.
- Hindi and Punjabi read through by a native speaker. The long product descriptions in the sample data are in English only.

## Not built yet

| Item | Note |
|---|---|
| Admin panel in Hindi and Punjabi | English only |
| Two-step sign-in for staff | Recommended before launch |
| Error monitoring | Recommended before launch |
| Credit notes for returns | GST needs these. Until then your accountant should issue them. |
| E-invoice and e-way bill | May be required, depending on turnover and value of goods. Ask your accountant. |
| Abandoned cart reminders | Consent is collected; nothing is sent |
| SMS, phone OTP | Email codes only |
| Expenses | Profit is gross profit only |
| Barcode scanning and labels | Barcodes are stored and searchable |
| Live courier tracking | Tracking numbers are entered by hand |
| Choosing single products for promotions, volume discounts and coupons | The API supports it; the forms offer categories |
| Hindi or Punjabi names on PDF invoices | Invoices print in English; customer names typed in these scripts will not print |

## Suggested order from here

1. Business details, photos, real catalogue, policy pages.
2. Razorpay test payments, email, staging server, practice restore.
3. Two-step sign-in, error monitoring, credit notes, independent security review.
4. Soft launch with a few dealers.
5. Admin languages, cart reminders, expenses, barcode labels.
