# API

Base address: `/api/v1`. JSON in and out. Send `X-Locale: hi` or `pa` for translated catalogue text.

**Sign-in:** session cookie. Call `GET /me` first, then send the `XSRF-TOKEN` cookie's value in the `X-XSRF-TOKEN` header with every POST, PUT, PATCH or DELETE.

**Money** is a decimal string (`"1180.00"`). **Quantities** are decimal strings. Never send floats.

**Errors:** `{ "message": "...", "code": "out_of_stock" }`, with `errors` by field for 422.

| Status | Meaning |
|---|---|
| 401, 403 | Not signed in, or the role lacks the permission |
| 409 | The cart, price or stock changed; reload and try again |
| 422 | Something needs correcting |
| 429 | Too many tries |

**Lists** return `{ data, meta: { page, pages, total, per_page } }` and accept `page`.

**Placing an order:** `POST /orders` needs `idempotency_key` (a new UUID for each order; reuse it when retrying) and `expected_total` (the total shown to the customer).

**Order and quotation addresses** use a long random token instead of a number. Treat the link as private.

Permissions are listed beside each admin route. Field rules are in the controllers' `validate` calls.

## Shop

| Method | Path | Notes |
|---|---|---|
| PATCH | `/account` | Signed in |
| GET | `/account/addresses` | Signed in |
| POST | `/account/addresses` | Signed in |
| PUT | `/account/addresses/{id}` | Signed in |
| DELETE | `/account/addresses/{id}` | Signed in |
| GET | `/account/orders` | Signed in |
| GET | `/account/payments` | Signed in |
| GET | `/account/quotes` | Signed in |
| GET | `/account/support` | Signed in |
| POST | `/auth/forgot` |  |
| POST | `/auth/login` |  |
| POST | `/auth/logout` |  |
| POST | `/auth/register` |  |
| POST | `/auth/resend` | Signed in |
| POST | `/auth/reset` |  |
| POST | `/auth/verify` | Signed in |
| GET | `/bootstrap` |  |
| POST | `/business` | Signed in |
| GET | `/cart` |  |
| POST | `/cart/bulk` |  |
| POST | `/cart/coupon` |  |
| POST | `/cart/items` |  |
| PATCH | `/cart/items/{id}` |  |
| DELETE | `/cart/items/{id}` |  |
| GET | `/delivery` |  |
| GET | `/home` |  |
| GET | `/me` |  |
| POST | `/orders` |  |
| POST | `/orders/track` |  |
| GET | `/orders/{token}` |  |
| POST | `/orders/{token}/cancel` |  |
| GET | `/orders/{token}/invoice` |  |
| POST | `/orders/{token}/pay` |  |
| POST | `/orders/{token}/returns` |  |
| POST | `/orders/{token}/verify-payment` |  |
| POST | `/payments/razorpay/webhook` |  |
| GET | `/products` |  |
| GET | `/products/by-ids` |  |
| POST | `/products/{product}/reviews` | Signed in |
| GET | `/products/{slug}` |  |
| POST | `/quotes` |  |
| GET | `/quotes/{token}` |  |
| POST | `/quotes/{token}/accept` |  |
| POST | `/quotes/{token}/decline` |  |
| GET | `/search/suggest` |  |
| GET | `/sitemap` |  |
| GET | `/states` |  |
| POST | `/support` |  |
| GET | `/wishlist` | Signed in |
| POST | `/wishlist/{product}` | Signed in |

## Admin

| Method | Path | Permission |
|---|---|---|
| GET | `/admin/audit` | Any staff |
| GET | `/admin/categories` | Any staff |
| POST | `/admin/categories` | Any staff |
| PUT | `/admin/categories/order` | Any staff |
| PUT | `/admin/categories/{id}` | Any staff |
| DELETE | `/admin/categories/{id}` | Any staff |
| GET | `/admin/customers` | Any staff |
| GET | `/admin/customers/{id}` | Any staff |
| PUT | `/admin/customers/{id}` | Any staff |
| PUT | `/admin/customers/{id}/business` | Any staff |
| GET | `/admin/dashboard` | Any staff |
| GET | `/admin/insights` | Any staff |
| GET | `/admin/inventory` | Any staff |
| POST | `/admin/inventory/adjust` | Any staff |
| GET | `/admin/inventory/export` | Any staff |
| POST | `/admin/inventory/import` | Any staff |
| GET | `/admin/inventory/movements` | Any staff |
| GET | `/admin/options` | Any staff |
| GET | `/admin/orders` | Any staff |
| GET | `/admin/orders/{id}` | Any staff |
| PATCH | `/admin/orders/{id}` | Any staff |
| POST | `/admin/orders/{id}/cancel` | Any staff |
| POST | `/admin/orders/{id}/dispatch` | Any staff |
| GET | `/admin/orders/{id}/invoice` | Any staff |
| POST | `/admin/orders/{id}/notes` | Any staff |
| GET | `/admin/orders/{id}/packing-slip` | Any staff |
| POST | `/admin/orders/{id}/payments` | Any staff |
| POST | `/admin/orders/{id}/refunds` | Any staff |
| POST | `/admin/orders/{id}/status` | Any staff |
| GET | `/admin/price-lists/{id}/items` | Any staff |
| POST | `/admin/price-lists/{id}/items` | Any staff |
| GET | `/admin/products` | Any staff |
| POST | `/admin/products` | Any staff |
| GET | `/admin/products/export` | Any staff |
| POST | `/admin/products/import` | Any staff |
| POST | `/admin/products/status` | Any staff |
| GET | `/admin/products/{id}` | Any staff |
| PUT | `/admin/products/{id}` | Any staff |
| DELETE | `/admin/products/{id}` | Any staff |
| POST | `/admin/products/{id}/images` | Any staff |
| PUT | `/admin/products/{id}/images/order` | Any staff |
| DELETE | `/admin/products/{id}/images/{image}` | Any staff |
| GET | `/admin/purchase-orders` | Any staff |
| POST | `/admin/purchase-orders` | Any staff |
| GET | `/admin/purchase-orders/{id}` | Any staff |
| PUT | `/admin/purchase-orders/{id}` | Any staff |
| POST | `/admin/purchase-orders/{id}/approve` | Any staff |
| POST | `/admin/purchase-orders/{id}/cancel` | Any staff |
| POST | `/admin/purchase-orders/{id}/receive` | Any staff |
| GET | `/admin/quotations` | Any staff |
| GET | `/admin/quotations/{id}` | Any staff |
| PUT | `/admin/quotations/{id}` | Any staff |
| GET | `/admin/quotations/{id}/file` | Any staff |
| GET | `/admin/reports` | Any staff |
| GET | `/admin/reports/{key}` | Any staff |
| GET | `/admin/returns` | Any staff |
| POST | `/admin/returns/{id}` | Any staff |
| GET | `/admin/reviews` | Any staff |
| PUT | `/admin/reviews/{id}` | Any staff |
| GET | `/admin/roles` | Any staff |
| POST | `/admin/roles` | Any staff |
| PUT | `/admin/roles/{id}` | Any staff |
| GET | `/admin/settings` | Any staff |
| PUT | `/admin/settings` | Any staff |
| GET | `/admin/staff` | Any staff |
| POST | `/admin/staff` | Any staff |
| PUT | `/admin/staff/{id}` | Any staff |
| GET | `/admin/suppliers/{id}` | Any staff |
| POST | `/admin/suppliers/{id}/payments` | Any staff |
| POST | `/admin/suppliers/{id}/returns` | Any staff |
| GET | `/admin/support` | Any staff |
| PUT | `/admin/support/{id}` | Any staff |
| GET | `/admin/variants` | Any staff |
| GET | `/admin/{resource}` | Checked per list |
| POST | `/admin/{resource}` | Checked per list |
| PUT | `/admin/{resource}/{id}` | Checked per list |
| DELETE | `/admin/{resource}/{id}` | Checked per list |

`{resource}` is one of: brands, attributes, coupons, promotions, price-tiers, banners, suppliers, locations, delivery-zones, price-lists.
