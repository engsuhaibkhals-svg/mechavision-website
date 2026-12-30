# Mechavision Commerce — فرۆشگا / Shop

Modulê firoştinê bo platforma Mechavision: berhem, kategorî, sebete, kirîn, dawakarî, lîsta arezû, nirxandin, vegerandin, deverên gihandinê, bac, kupon û stok. Sê ziman: **Kurdî (ku)**, **Erebî (ar)**, **Îngilîzî (en)** — RTL bo ku/ar.

A complete shop module for the Mechavision PHP platform: products, categories, cart, checkout, orders, wishlist, reviews, returns, shipping zones, tax rates, extended coupons and inventory stock movements. Trilingual (Kurdish / Arabic / English), RTL for ku/ar, Living Eye design (black `#050506`, red `#e8102e`, silver), prices in Iraqi dinar (IQD).

## دامەزراندن / Install

1. Di phpMyAdmin de databasa `mechavision` veke û `schema.sql` import bike.
   Hemû tablo bi pêşgira `mv_shop_` tên çêkirin (InnoDB, utf8mb4) û daneyên
   destpêkê (26 berhemên robotîk/vîzyonê, 8 kategorî, 8 deverên gihandinê,
   kupon, nirxandin) tên zêdekirin. Import dîsa jî ewle ye
   (`IF NOT EXISTS` + `INSERT IGNORE`).
2. Rûpela giştî: `modules/commerce/index.php`
3. Rûpela rêvebirinê: `modules/commerce/admin.php` — heman têketina adminê ya
   platformê bi kar tîne (`../../admin/login.php`).

1. In phpMyAdmin open the `mechavision` database and import `schema.sql`.
   All tables use the `mv_shop_` prefix (InnoDB, utf8mb4) and seed data is
   inserted (26 robotics/vision products, 8 categories, 8 shipping zones,
   coupons, reviews). Re-importing is safe (`IF NOT EXISTS` + `INSERT IGNORE`).
2. Public shop: `modules/commerce/index.php`
3. Admin: `modules/commerce/admin.php` — uses the platform admin login
   (`../../admin/login.php`).

Heke tablo nehatibin danîn, rûpel peyameke zelal nîşan dide, ne xeletiyeke fatal. If the tables are missing, pages show a clear import note instead of crashing.
## فایلەکان / Files

| File | Purpose |
|---|---|
| `index.php` | Public shop: listing (search/filter/sort/paginate), product detail + gallery + reviews, session cart + drawer, checkout creating orders, wishlist, order tracking + return request |
| `admin.php` | Dashboard stats, CRUD for products/categories/zones/tax/coupons, order status workflow, returns, inventory adjustments + movement log, review moderation |
| `lib.php` | Pure logic (cart totals, tax, shipping, coupons, stock, order numbers, validation — unit-tested) + DB layer (prepared statements, transactional order creation with stock locking) |
| `schema.sql` | 13 tables + realistic ku/ar/en seed data |
| `lang.php` | UI strings, 200+ keys in each of ku/ar/en |
| `module.css` | Living Eye components on the platform CSS variables |
| `module.js` | Cart drawer, quantity pickers, live filters, gallery/lightbox, star input, toasts, shipping preview |
| `tests.php` | CLI tests: `php tests.php` |
| `README.md` | This file |

## تایبەتمەندییەکان / Features

- **Catalogue** — search across ku/ar/en names, SKU and brand; category chips
  with counts; price range, in-stock and on-sale filters; 6 sort orders;
  pagination (12/24/48); sale/new/featured badges; rating stars; stock states.
- **Product page** — gallery with thumbnails + lightbox, specs, quantity
  picker, buy-now, wishlist, related products, approved reviews with
  helpful votes, review form (moderated before publishing).
- **Cart** — session cart, slide-in drawer, quantity editing with stock
  clamping, coupon apply/remove, live line totals.
- **Checkout** — validated form (Iraqi phone normalization), shipping zone
  with ETA + free-shipping threshold preview, payment methods
  (cash/card on delivery, bank transfer), tax on discounted subtotal.
- **Orders** — transactional creation: stock re-checked with row locks,
  stock decremented, items/events/stock movements/coupon use recorded;
  order numbers like `MV-20261230-00001`; customer tracking by
  order number + phone; status timeline; return requests after delivery.
- **Coupons (extended)** — percent/fixed, minimum subtotal, discount cap,
  category scope, free-shipping coupons, usage limits, start/expiry windows.
- **Admin** — revenue/orders/low-stock dashboard, top products, full CRUD,
  order status + payment status with automatic restock on cancel/refund,
  returns workflow, inventory adjustments with an audit movement log,
  review approval.
- **Security** — CSRF on every POST, prepared statements only, escaped
  output everywhere, admin session required, no passwords stored.

## تاقیکردنەوە / Tests

```bash
cd modules/commerce php -l index.php && php -l admin.php && php -l lib.php php tests.php   # pure-logic assertions, prints PASS/FAIL, exit code 0/1
```

## تێبینی / Notes

- نرخەکان بە دیناری عێراقین (IQD). باجی بنەڕەتی ٠٪ـە (لە عێراق VATی گشتی نییە)؛
  لە بەڕێوەبردندا دەتوانیت ڕێژە زیاد بکەیت.
- Prices are IQD. Default tax is 0% (Iraq has no general VAT); add rates in
  the admin Tax tab and mark one as default.
- Wêneyên berheman bi URL tên danîn (admin → Products → Image URL / Gallery).
  Product images are URLs set in admin (Image URL + one gallery URL per line);
  without an image the Living Eye mark is shown.
- Sebete û lîsta arezû di sessionê de ne; dawakarî tenê piştî checkoutê
  di databasê de tên tomarkirin.
- Cart and wishlist live in the session; only completed checkouts write
  orders to the database.
