# Database

PostgreSQL 16. The source of truth is `backend/database/migrations`; this file is generated from the resulting database.

## Conventions

- Money is `decimal`, never floating point. Code calculates in whole paise.
- Quantities are `decimal(…,3)` in the product's base unit.
- `i18n` columns hold Hindi and Punjabi text: `{"hi": {"name": "…"}, "pa": {…}}`.
- `order_items` and `invoices.seller` are copies taken at the time of sale.
- `inventory_movements` is append-only: a trigger blocks changes and deletions.
- `sales_lines` is a view: confirmed, not cancelled, net of returns. All sales figures use it.

## Where the brief's names differ

| Brief | Here |
|---|---|
| customer_profiles | `users` and `business_profiles` |
| product_attributes | `attributes` and `attribute_category` |
| wishlists | `wishlist_items` (one list per customer) |

## Main relationships

```mermaid
erDiagram
  categories ||--o{ products : holds
  brands ||--o{ products : makes
  products ||--|{ product_variants : "comes in"
  product_variants ||--o{ variant_attribute_values : "thickness, size"
  product_variants ||--o{ inventory : "stocked at"
  inventory_locations ||--o{ inventory : holds
  product_variants ||--o{ inventory_movements : ledger
  users ||--o| business_profiles : "trades as"
  price_lists ||--o{ business_profiles : "agreed prices"
  users ||--o{ orders : places
  orders ||--|{ order_items : contains
  order_items ||--o{ stock_reservations : holds
  orders ||--o{ payments : "paid by"
  orders ||--o{ refunds : returns
  orders ||--o{ shipments : "sent in"
  orders ||--o| invoices : "billed on"
  quotations |o--o| orders : becomes
  suppliers ||--o{ purchase_orders : supplies
  purchase_orders ||--o{ goods_received_notes : "received on"
```

## People and access

### users

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(120) |  |
| email | varchar(255) |  |
| phone | varchar(20) | optional |
| email_verified_at | timestamp | optional |
| password | varchar(255) |  |
| is_staff | boolean |  |
| status | varchar(20) |  |
| locale | varchar(5) |  |
| marketing_consent | boolean |  |
| discount_percent | decimal(5,2) |  |
| staff_note | text | optional |
| remember_token | varchar(100) | optional |

Unique: `(email)`

### otp_codes

| Column | Type | |
|---|---|---|
| id | bigint |  |
| email | varchar(255) |  |
| purpose | varchar(30) |  |
| code_hash | varchar(255) |  |
| attempts | smallint |  |
| expires_at | timestamp |  |
| used_at | timestamp | optional |

### roles

| Column | Type | |
|---|---|---|
| id | bigint |  |
| slug | varchar(60) |  |
| name | varchar(80) |  |
| is_system | boolean |  |

Unique: `(slug)`

### permissions

| Column | Type | |
|---|---|---|
| id | bigint |  |
| slug | varchar(60) |  |
| name | varchar(120) |  |
| group | varchar(60) |  |

Unique: `(slug)`

### permission_role

| Column | Type | |
|---|---|---|
| role_id | bigint | → roles |
| permission_id | bigint | → permissions |

### role_user

| Column | Type | |
|---|---|---|
| user_id | bigint | → users |
| role_id | bigint | → roles |

### customer_addresses

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users |
| label | varchar(40) | optional |
| name | varchar(120) |  |
| phone | varchar(20) |  |
| line1 | varchar(255) |  |
| line2 | varchar(255) | optional |
| city | varchar(80) |  |
| state | varchar(60) |  |
| pincode | varchar(6) |  |
| is_default | boolean |  |

### business_profiles

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users |
| legal_name | varchar(160) |  |
| trade_name | varchar(160) | optional |
| gstin | varchar(15) |  |
| business_type | varchar(40) | optional |
| status | varchar(20) |  |
| status_note | varchar(300) | optional |
| price_list_id | bigint | → price_lists, optional |
| credit_limit | decimal(14,2) |  |
| credit_days | smallint |  |
| reviewed_at | timestamp | optional |
| reviewed_by | bigint | → users, optional |

Unique: `(user_id)`

### audit_logs

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users, optional |
| action | varchar(80) |  |
| subject_type | varchar(255) | optional |
| subject_id | bigint | optional |
| before | jsonb | optional |
| after | jsonb | optional |
| ip | varchar(45) | optional |

### notifications

| Column | Type | |
|---|---|---|
| id | uuid |  |
| type | varchar(255) |  |
| notifiable_type | varchar(255) |  |
| notifiable_id | bigint |  |
| data | jsonb |  |
| read_at | timestamp | optional |

### settings

| Column | Type | |
|---|---|---|
| key | varchar(80) |  |
| value | jsonb | optional |

### sequences

| Column | Type | |
|---|---|---|
| name | varchar(60) |  |
| value | bigint |  |

## Catalogue

### categories

| Column | Type | |
|---|---|---|
| id | bigint |  |
| parent_id | bigint | → categories, optional |
| name | varchar(120) |  |
| i18n | jsonb |  |
| slug | varchar(140) |  |
| description | text | optional |
| material | varchar(30) |  |
| position | integer |  |
| is_visible | boolean |  |

Unique: `(slug)`

### brands

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(120) |  |
| slug | varchar(140) |  |
| description | text | optional |
| logo_path | varchar(255) | optional |
| is_featured | boolean |  |
| is_visible | boolean |  |

Unique: `(name)`, `(slug)`

### attributes

| Column | Type | |
|---|---|---|
| id | bigint |  |
| code | varchar(60) |  |
| name | varchar(80) |  |
| i18n | jsonb |  |
| type | varchar(20) |  |
| unit | varchar(20) | optional |
| is_variant | boolean |  |
| is_filterable | boolean |  |
| position | integer |  |

Unique: `(code)`

### attribute_category

| Column | Type | |
|---|---|---|
| attribute_id | bigint | → attributes |
| category_id | bigint | → categories |

### products

| Column | Type | |
|---|---|---|
| id | bigint |  |
| category_id | bigint | → categories |
| brand_id | bigint | → brands, optional |
| name | varchar(180) |  |
| i18n | jsonb |  |
| slug | varchar(200) |  |
| summary | varchar(300) | optional |
| description | text | optional |
| status | varchar(20) |  |
| published_at | timestamp | optional |
| is_featured | boolean |  |
| show_when_out_of_stock | boolean |  |
| allow_custom_size | boolean |  |
| base_unit | varchar(20) |  |
| hsn_code | varchar(10) | optional |
| gst_rate | decimal(5,2) |  |
| swatch | varchar(9) | optional |
| meta_title | varchar(180) | optional |
| meta_description | varchar(300) | optional |
| search_text | text | optional |
| min_price | decimal(12,2) | optional |
| sales_count | integer |  |
| rating_avg | decimal(3,2) |  |
| rating_count | integer |  |
| deleted_at | timestamp | optional |

Unique: `(slug)`

### product_attribute_values

| Column | Type | |
|---|---|---|
| id | bigint |  |
| product_id | bigint | → products |
| attribute_id | bigint | → attributes |
| value | varchar(160) |  |

Unique: `(product_id, attribute_id)`

### product_variants

| Column | Type | |
|---|---|---|
| id | bigint |  |
| product_id | bigint | → products |
| sku | varchar(60) |  |
| barcode | varchar(60) | optional |
| label | varchar(180) |  |
| description | varchar(500) | optional |
| mrp | decimal(12,2) |  |
| price | decimal(12,2) |  |
| wholesale_price | decimal(12,2) | optional |
| cost_price | decimal(12,2) |  |
| wholesale_moq | decimal(14,3) |  |
| area_sqft | decimal(10,3) | optional |
| weight_kg | decimal(10,3) | optional |
| low_stock_threshold | decimal(14,3) |  |
| lead_time_days | smallint |  |
| is_active | boolean |  |
| position | integer |  |
| deleted_at | timestamp | optional |

Unique: `(sku)`, `(barcode)`

Rule: `CHECK (((mrp >= (0)::numeric) AND (price >= (0)::numeric) AND (price <= mrp) AND (cost_price >= (0)::numeric) AND ((wholesale_price IS NULL) OR (wholesale_price >= (0)::numeric))))`

### variant_attribute_values

| Column | Type | |
|---|---|---|
| id | bigint |  |
| variant_id | bigint | → product_variants |
| attribute_id | bigint | → attributes |
| value | varchar(160) |  |

Unique: `(variant_id, attribute_id)`

### variant_units

| Column | Type | |
|---|---|---|
| id | bigint |  |
| variant_id | bigint | → product_variants |
| unit | varchar(20) |  |
| factor | decimal(14,3) |  |
| price | decimal(12,2) | optional |

Unique: `(variant_id, unit)`

Rule: `CHECK ((factor > (0)::numeric))`

### product_images

| Column | Type | |
|---|---|---|
| id | bigint |  |
| product_id | bigint | → products |
| variant_id | bigint | → product_variants, optional |
| path | varchar(255) |  |
| alt | varchar(255) | optional |
| position | integer |  |

### reviews

| Column | Type | |
|---|---|---|
| id | bigint |  |
| product_id | bigint | → products |
| user_id | bigint | → users |
| rating | smallint |  |
| title | varchar(120) | optional |
| body | text | optional |
| is_verified_purchase | boolean |  |
| status | varchar(20) |  |

Unique: `(product_id, user_id)`

Rule: `CHECK (((rating >= 1) AND (rating <= 5)))`

### banners

| Column | Type | |
|---|---|---|
| id | bigint |  |
| title | varchar(120) |  |
| subtitle | varchar(240) | optional |
| i18n | jsonb |  |
| link | varchar(200) | optional |
| cta | varchar(40) | optional |
| position | integer |  |
| is_active | boolean |  |
| starts_at | timestamp | optional |
| ends_at | timestamp | optional |

### search_logs

| Column | Type | |
|---|---|---|
| id | bigint |  |
| term | varchar(120) |  |
| results | integer |  |

## Pricing

### price_lists

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(120) |  |
| description | varchar(240) | optional |
| is_active | boolean |  |

Unique: `(name)`

### price_list_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| price_list_id | bigint | → price_lists |
| variant_id | bigint | → product_variants |
| price | decimal(12,2) |  |

Unique: `(price_list_id, variant_id)`

### price_tiers

| Column | Type | |
|---|---|---|
| id | bigint |  |
| category_id | bigint | → categories, optional |
| product_id | bigint | → products, optional |
| audience | varchar(20) |  |
| min_quantity | decimal(14,3) |  |
| percent_off | decimal(5,2) |  |

### promotions

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(120) |  |
| type | varchar(10) |  |
| value | decimal(12,2) |  |
| category_id | bigint | → categories, optional |
| product_id | bigint | → products, optional |
| audience | varchar(20) |  |
| is_active | boolean |  |
| starts_at | timestamp | optional |
| ends_at | timestamp | optional |

### coupons

| Column | Type | |
|---|---|---|
| id | bigint |  |
| code | varchar(40) |  |
| description | varchar(200) | optional |
| type | varchar(10) |  |
| value | decimal(12,2) |  |
| max_discount | decimal(12,2) | optional |
| min_cart_value | decimal(12,2) |  |
| audience | varchar(20) |  |
| category_id | bigint | → categories, optional |
| product_id | bigint | → products, optional |
| user_id | bigint | → users, optional |
| usage_limit | integer | optional |
| per_customer_limit | integer | optional |
| is_active | boolean |  |
| starts_at | timestamp | optional |
| ends_at | timestamp | optional |

Unique: `(code)`

## Stock and purchasing

### inventory_locations

| Column | Type | |
|---|---|---|
| id | bigint |  |
| code | varchar(20) |  |
| name | varchar(120) |  |
| address | varchar(255) | optional |
| is_default | boolean |  |
| is_active | boolean |  |

Unique: `(code)`, `(is_default)`

### inventory

| Column | Type | |
|---|---|---|
| id | bigint |  |
| variant_id | bigint | → product_variants |
| location_id | bigint | → inventory_locations |
| on_hand | decimal(14,3) |  |
| reserved | decimal(14,3) |  |
| damaged | decimal(14,3) |  |

Unique: `(variant_id, location_id)`

Rule: `CHECK (((on_hand >= (0)::numeric) AND (reserved >= (0)::numeric) AND (damaged >= (0)::numeric) AND (reserved <= on_hand)))`

### inventory_movements

| Column | Type | |
|---|---|---|
| id | bigint |  |
| variant_id | bigint | → product_variants |
| location_id | bigint | → inventory_locations |
| bucket | varchar(10) |  |
| type | varchar(30) |  |
| quantity | decimal(14,3) |  |
| previous_quantity | decimal(14,3) |  |
| new_quantity | decimal(14,3) |  |
| unit_cost | decimal(12,2) | optional |
| reason | varchar(240) |  |
| reference_type | varchar(255) | optional |
| reference_id | bigint | optional |
| user_id | bigint | → users, optional |

Rule: `CHECK (((previous_quantity + quantity) = new_quantity))`

### stock_reservations

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| order_item_id | bigint | → order_items |
| variant_id | bigint | → product_variants |
| location_id | bigint | → inventory_locations |
| quantity | decimal(14,3) |  |
| status | varchar(20) |  |

### suppliers

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(160) |  |
| contact_person | varchar(120) | optional |
| phone | varchar(20) | optional |
| email | varchar(255) | optional |
| gstin | varchar(15) | optional |
| address | text | optional |
| payment_days | smallint |  |
| notes | text | optional |
| is_active | boolean |  |

### purchase_orders

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| supplier_id | bigint | → suppliers |
| location_id | bigint | → inventory_locations |
| status | varchar(30) |  |
| expected_at | date | optional |
| subtotal | decimal(14,2) |  |
| tax_total | decimal(14,2) |  |
| grand_total | decimal(14,2) |  |
| notes | text | optional |
| created_by | bigint | → users, optional |
| approved_by | bigint | → users, optional |
| approved_at | timestamp | optional |

Unique: `(number)`

### purchase_order_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| purchase_order_id | bigint | → purchase_orders |
| variant_id | bigint | → product_variants |
| quantity | decimal(14,3) |  |
| received_quantity | decimal(14,3) |  |
| unit_cost | decimal(12,2) |  |
| gst_rate | decimal(5,2) |  |

Unique: `(purchase_order_id, variant_id)`

Rule: `CHECK (((quantity > (0)::numeric) AND (received_quantity >= (0)::numeric) AND (received_quantity <= quantity)))`

### goods_received_notes

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| purchase_order_id | bigint | → purchase_orders |
| supplier_id | bigint | → suppliers |
| supplier_invoice_no | varchar(60) | optional |
| supplier_invoice_date | date | optional |
| amount_due | decimal(14,2) |  |
| due_date | date | optional |
| received_by | bigint | → users, optional |

Unique: `(number)`

### goods_received_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| goods_received_note_id | bigint | → goods_received_notes |
| variant_id | bigint | → product_variants |
| accepted_quantity | decimal(14,3) |  |
| damaged_quantity | decimal(14,3) |  |
| unit_cost | decimal(12,2) |  |

### purchase_returns

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| supplier_id | bigint | → suppliers |
| variant_id | bigint | → product_variants |
| location_id | bigint | → inventory_locations |
| bucket | varchar(10) |  |
| quantity | decimal(14,3) |  |
| amount | decimal(14,2) |  |
| reason | varchar(240) |  |
| created_by | bigint | → users, optional |

Unique: `(number)`

### supplier_payments

| Column | Type | |
|---|---|---|
| id | bigint |  |
| supplier_id | bigint | → suppliers |
| amount | decimal(14,2) |  |
| method | varchar(30) |  |
| reference | varchar(120) | optional |
| paid_on | date |  |
| created_by | bigint | → users, optional |

## Orders and payments

### carts

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users, optional |
| token | uuid |  |
| coupon_code | varchar(40) | optional |
| reminded_at | timestamp | optional |

Unique: `(user_id)`, `(token)`

### cart_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| cart_id | bigint | → carts |
| variant_id | bigint | → product_variants |
| unit | varchar(20) |  |
| quantity | decimal(14,3) |  |
| saved_for_later | boolean |  |

Unique: `(cart_id, variant_id, unit)`

### wishlist_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users |
| product_id | bigint | → products |

Unique: `(user_id, product_id)`

### delivery_zones

| Column | Type | |
|---|---|---|
| id | bigint |  |
| name | varchar(80) |  |
| pincode_prefix | varchar(6) |  |
| charge | decimal(12,2) |  |
| free_above | decimal(12,2) | optional |
| days_min | smallint |  |
| days_max | smallint |  |
| cod_allowed | boolean |  |
| is_active | boolean |  |

Unique: `(pincode_prefix)`

### orders

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| access_token | varchar(64) |  |
| idempotency_key | varchar(80) | optional |
| user_id | bigint | → users, optional |
| customer_type | varchar(20) |  |
| status | varchar(30) |  |
| payment_method | varchar(20) |  |
| payment_status | varchar(30) |  |
| fulfilment | varchar(20) |  |
| customer_name | varchar(120) |  |
| email | varchar(255) |  |
| phone | varchar(20) |  |
| shipping_address | jsonb | optional |
| billing_address | jsonb |  |
| gstin | varchar(15) | optional |
| business_name | varchar(160) | optional |
| place_of_supply | varchar(60) | optional |
| subtotal | decimal(14,2) |  |
| coupon_discount | decimal(14,2) |  |
| coupon_id | bigint | → coupons, optional |
| coupon_code | varchar(40) | optional |
| delivery_charge | decimal(12,2) |  |
| tax_total | decimal(14,2) |  |
| grand_total | decimal(14,2) |  |
| paid_total | decimal(14,2) |  |
| refunded_total | decimal(14,2) |  |
| credit_due_on | date | optional |
| locale | varchar(5) |  |
| customer_note | text | optional |
| delivery_instructions | text | optional |
| attention | varchar(300) | optional |
| assigned_to | bigint | → users, optional |
| delivery_person | varchar(120) | optional |
| payment_expires_at | timestamp | optional |
| confirmed_at | timestamp | optional |

Unique: `(number)`, `(access_token)`, `(idempotency_key)`

Rule: `CHECK (((grand_total >= (0)::numeric) AND (paid_total >= (0)::numeric) AND (refunded_total >= (0)::numeric) AND (refunded_total <= paid_total)))`

### order_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| variant_id | bigint | → product_variants, optional |
| product_name | varchar(200) |  |
| variant_label | varchar(200) | optional |
| sku | varchar(60) | optional |
| brand_name | varchar(120) | optional |
| category_name | varchar(120) | optional |
| hsn_code | varchar(10) | optional |
| specs | jsonb | optional |
| unit | varchar(20) |  |
| unit_factor | decimal(14,3) |  |
| quantity | decimal(14,3) |  |
| base_quantity | decimal(14,3) |  |
| unit_mrp | decimal(12,2) |  |
| unit_price | decimal(12,2) |  |
| discount | decimal(14,2) |  |
| line_total | decimal(14,2) |  |
| gst_rate | decimal(5,2) |  |
| taxable_value | decimal(14,2) |  |
| tax_amount | decimal(14,2) |  |
| unit_cost | decimal(12,2) |  |
| shipped_quantity | decimal(14,3) |  |
| returned_quantity | decimal(14,3) |  |

Rule: `CHECK (((quantity > (0)::numeric) AND (shipped_quantity <= base_quantity) AND (returned_quantity <= shipped_quantity)))`

### order_status_history

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| from_status | varchar(30) | optional |
| to_status | varchar(30) |  |
| note | varchar(300) | optional |
| user_id | bigint | → users, optional |

### order_notes

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| user_id | bigint | → users, optional |
| body | text |  |

### shipments

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| order_id | bigint | → orders |
| carrier | varchar(80) | optional |
| tracking_number | varchar(120) | optional |
| vehicle_number | varchar(30) | optional |
| driver_phone | varchar(20) | optional |
| dispatched_at | timestamp |  |
| delivered_at | timestamp | optional |
| created_by | bigint | → users, optional |

Unique: `(number)`

### shipment_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| shipment_id | bigint | → shipments |
| order_item_id | bigint | → order_items |
| quantity | decimal(14,3) |  |

### invoices

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| order_id | bigint | → orders |
| seller | jsonb |  |
| taxable_total | decimal(14,2) |  |
| cgst | decimal(14,2) |  |
| sgst | decimal(14,2) |  |
| igst | decimal(14,2) |  |
| grand_total | decimal(14,2) |  |
| issued_at | timestamp |  |

Unique: `(number)`, `(order_id)`

### payments

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| provider | varchar(20) |  |
| provider_order_id | varchar(80) | optional |
| provider_payment_id | varchar(80) | optional |
| method | varchar(30) | optional |
| status | varchar(20) |  |
| amount | decimal(14,2) |  |
| reference | varchar(120) | optional |
| error | varchar(300) | optional |
| recorded_by | bigint | → users, optional |
| captured_at | timestamp | optional |

Unique: `(provider_payment_id)`

### payment_events

| Column | Type | |
|---|---|---|
| id | bigint |  |
| provider | varchar(20) |  |
| event_id | varchar(120) |  |
| type | varchar(80) |  |
| payload | jsonb |  |
| processed_at | timestamp | optional |

Unique: `(provider, event_id)`

### refunds

| Column | Type | |
|---|---|---|
| id | bigint |  |
| order_id | bigint | → orders |
| payment_id | bigint | → payments, optional |
| idempotency_key | varchar(80) |  |
| amount | decimal(14,2) |  |
| method | varchar(30) |  |
| provider_refund_id | varchar(80) | optional |
| status | varchar(20) |  |
| reason | varchar(240) |  |
| created_by | bigint | → users, optional |

Unique: `(idempotency_key)`, `(provider_refund_id)`

### return_requests

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| order_id | bigint | → orders |
| order_item_id | bigint | → order_items |
| quantity | decimal(14,3) |  |
| reason | varchar(60) |  |
| details | text | optional |
| status | varchar(20) |  |
| staff_note | varchar(300) | optional |

Unique: `(number)`

## Enquiries

### quotations

| Column | Type | |
|---|---|---|
| id | bigint |  |
| number | varchar(40) |  |
| access_token | varchar(64) |  |
| user_id | bigint | → users, optional |
| status | varchar(20) |  |
| customer_name | varchar(120) |  |
| email | varchar(255) |  |
| phone | varchar(20) |  |
| business_name | varchar(160) | optional |
| pincode | varchar(6) | optional |
| message | text | optional |
| attachment_path | varchar(255) | optional |
| attachment_name | varchar(255) | optional |
| staff_reply | text | optional |
| delivery_charge | decimal(12,2) |  |
| grand_total | decimal(14,2) |  |
| valid_until | date | optional |
| order_id | bigint | → orders, optional |
| quoted_by | bigint | → users, optional |

Unique: `(number)`, `(access_token)`

### quotation_items

| Column | Type | |
|---|---|---|
| id | bigint |  |
| quotation_id | bigint | → quotations |
| variant_id | bigint | → product_variants, optional |
| description | varchar(300) |  |
| dimensions | varchar(120) | optional |
| quantity | decimal(14,3) |  |
| unit | varchar(20) |  |
| unit_price | decimal(12,2) | optional |
| gst_rate | decimal(5,2) |  |

### support_requests

| Column | Type | |
|---|---|---|
| id | bigint |  |
| user_id | bigint | → users, optional |
| order_id | bigint | → orders, optional |
| name | varchar(120) |  |
| email | varchar(255) | optional |
| phone | varchar(20) |  |
| subject | varchar(160) |  |
| message | text |  |
| status | varchar(20) |  |
| reply | text | optional |
