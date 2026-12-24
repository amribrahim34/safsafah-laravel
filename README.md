# Safsafah — Bilingual Beauty E-Commerce Backend

A production-grade REST API powering **Safsafah**, a skincare & beauty e-commerce platform serving the Arabic and English markets. A single Laravel codebase serves three clients: the public **website**, the **mobile app**, and an **admin dashboard**.

![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?logo=mysql&logoColor=white)
![Algolia](https://img.shields.io/badge/Search-Algolia-5468FF?logo=algolia&logoColor=white)
![Pest](https://img.shields.io/badge/Tests-Pest%204-F28D1A)

---

## Highlights

- **Three API surfaces, one domain layer** — website, mobile app and admin APIs share models and business logic but have their own controllers, routes and API Resources, so each client gets exactly the payload it needs.
- **Fully bilingual (AR/EN)** — localized content fields (`name_ar` / `name_en`, per-language slugs, FAQs), locale negotiation through `Accept-Language`, and translated response messages.
- **Personalized beauty experience** — a *beauty profile* questionnaire (skin **and hair** branches) links users to products tagged with skin/hair types, concerns and **active ingredients**. The questions are public so guests can take the quiz; saving a profile needs an account.
- **Routines** — named product sets linked to skin/hair types and concerns. Each step carries morning/night, frequency, amount, wait time and a warning; routines also have Do/Don't lists and FAQs. Public list (type/concern/target filters and ranking) and detail by English or Arabic slug, with slug-history redirects. A routine is indexable only when active, with 2+ steps and an intro.
- **SEO-driven catalog** — dedicated landing pages for categories, brands, active ingredients and skin concerns (meta fields, FAQs, routines, "pairs well with / avoid mixing with"), with a versioned cache for cheap bulk invalidation.
- **Google Merchant Center feeds** — scheduled generation of XML/TSV product feeds per locale, with GTIN validation, availability from `is_available` (a sold-out product stays in the feed as `out_of_stock`) and shipping times aligned with the 3–7 day promise.
- **URL safety** — old product slugs keep working (recorded as they change, and product edits no longer change published URLs); `slugs:import-redirects` imports recovered redirects.
- **Loyalty & promotions** — points are earned when an order is *completed* (on what was paid for products), reversed on cancel/refund/fail, and can be spent at checkout (`usePoints` / `pointsToRedeem`). Points never combine with a promo code, a gift-wheel code or a discounted product (`GET /points` reports `cart.blockedBy`). Promo codes support usage limits, expiry and minimum order value, return a clear 422 reason when they fail, work on guest orders (`orders/guest/quote`) and can be removed from the cart.
- **Gift wheel** — weighted prizes, a server-side pick, one spin per email/account every 30 days, 5 spins per IP per hour, and unique single-use codes valid 7 days. A used or expired code is never handed out again, and winners get one branded reminder email 5 days before their code expires.
- **Collaborator program** — customers apply, an admin approves them, sets a commission rate and links promo codes (new or existing). A commission is recorded when an order uses the code and becomes payable only once the order is `COMPLETED`; canceled, refunded or failed orders earn nothing. Admins record payouts, and can add, edit or delete collaborators (deleting is blocked once commissions or payouts exist — suspend instead).
- **Sourcing & suppliers** — suppliers with wholesale prices per product, an `is_available` flag, a pending-orders sourcing view and per-order supplier availability, cost and profit.
- **Shipping** — price, book and track a parcel through carriers behind a `ShippingProvider` interface (Aramex first; another carrier is one class plus one config line). Customers follow their parcel at `GET orders/{id}/tracking`.
- **Push notifications** — FCM HTTP v1 with no SDK. Devices register their token (signed in or not) and are kept on topics (language, guest/registered, buyers, skin/hair care, region). Admins send to a topic, a topic combination or one customer, with a send log. Customers also get an automatic push when their order is received and when it is confirmed, shipped, delivered, canceled or refunded.
- **Email** — order confirmation, status emails (confirmed/shipped/delivered/canceled/refunded) and a welcome email, in Arabic RTL templates with product thumbnails and WhatsApp/call/email buttons. Only sent to real addresses (the guest placeholder and dummy domains are rejected) and sent after the response so they never slow checkout. Password reset has expiring tokens and rate limits.
- **Google sign-in** — `POST /api/auth/google` verifies the Google ID token, links by email or creates a verified user, and fires `Registered` so the welcome email runs.
- **Admin notifications** — per-admin notifications for new orders, cancellations, status changes (with who made them) and collaborator applications, served from `/api/admin/notifications`.
- **Accounting** — double-entry ledger, expenses, supplier purchases and payables, stock at average cost with expiry dates, sales and profit per order, courier COD collections, reports and month close.
- **Customer follow-up (CRM)** — contacts matched by Egyptian mobile number and linked to orders, a Today list, offer log, do-not-contact, check-in and refill reminders, and a daily summary email.
- **Admin-created orders** — staff can place an order for a customer, with a saved or new address.
- **Back-in-stock alerts** — shoppers ask to be told when a sold-out product returns; they get one email and push, and the admin sees who is waiting.
- **Account deletion** — customers can delete their account; their orders are kept.
- **Event-driven order lifecycle** — order creation, status changes and payment outcomes emit events handled by decoupled listeners (notifications, email, points).
- **Rich product media** — multi-image + video uploads with MIME verification via `finfo`, quotas, UUID filenames, reordering, primary image selection and async video thumbnail extraction.
- **Full-text search** — Algolia via Laravel Scout, with multilingual, relation-aware search documents.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Language / Framework | PHP 8.2+, Laravel 12 |
| Auth | Laravel Sanctum (token-based; separate user & admin actors) |
| Database | MySQL (SQLite-compatible for local dev) |
| Search | Laravel Scout + Algolia (`scout-extended`) |
| Queue / Cache | Database-backed queues and cache (swappable to Redis) |
| Push | Firebase Cloud Messaging HTTP v1 (service-account JWT, no SDK) |
| Shipping | Aramex adapter behind a `ShippingProvider` interface |
| Exports | Maatwebsite Excel |
| Testing | Pest 4 + Pest Laravel plugin |
| Code style | Laravel Pint |
| Frontend tooling | Vite 7, Tailwind CSS 4 (assets only; the app is API-first) |

---

## Architecture

```
                 ┌──────────────┐  ┌──────────────┐  ┌──────────────┐
                 │   Website    │  │  Mobile App  │  │ Admin Panel  │
                 └──────┬───────┘  └──────┬───────┘  └──────┬───────┘
                        │                 │                 │
                  /api/…            /api/app/…         /api/admin/…
                        │                 │                 │
        ┌───────────────▼─────────────────▼─────────────────▼───────────────┐
        │  Middleware: SetLocale (AR/EN) · auth:sanctum · is_admin           │
        ├────────────────────────────────────────────────────────────────────┤
        │  Controllers (thin)   Website/ · App/ · Admin/ · Feeds/            │
        │  Form Requests (validation)  ·  API Resources (per-client shape)   │
        ├────────────────────────────────────────────────────────────────────┤
        │  Service layer — business logic                                    │
        │  Services/Website · Services/Admin · PointsService · Slug · Feeds  │
        ├────────────────────────────────────────────────────────────────────┤
        │  Eloquent Models + Concerns · Enums · Custom validation Rules      │
        ├──────────────┬──────────────────┬──────────────────┬───────────────┤
        │ MySQL        │ Algolia (Scout)  │ Queue / Events   │ File storage  │
        └──────────────┴──────────────────┴──────────────────┴───────────────┘
```

### Design principles

- **Thin controllers, fat services.** Controllers only translate HTTP to service calls; logic lives in `app/Services/*`, split by audience (`Admin`, `Website`) and feature (e.g. `Website/Orders/OrderCalculationService`, `GuestOrderService`).
- **Audience-specific API Resources.** `Http/Resources/{Admin,Website,App}` keep response contracts independent — an admin change never leaks into the storefront. Shared formatting is extracted into traits (`FormatsProductMedia`).
- **Event-driven side effects.** `OrderCreated`, `OrderStatusChanged`, `PaymentSuccess`, `PaymentFail` → listeners (`AwardPurchasePoints`, `SendOrderCreatedNotification`, `NotifyOrderStatusChanged`, …) keep the checkout path simple and extensible.
- **Type-safe domain values.** Backed enums (`OrderStatusEnum`, `PointsTransactionTypeEnum`, …) instead of magic strings.
- **Reusable model behavior** via traits such as `HasSeoLandingPage` (casts, scopes, shared SEO fields).
- **Transactional integrity.** Order placement and stock-/points-affecting flows run inside DB transactions.

### Project structure

```
app/
├── Console/Commands/     Discount expiry, Merchant feed, gift-wheel reminders, push topic sync,
│                         hair/skin catalog split, slug redirect import
├── Enums/                Order, shipment, collaborator and points enums
├── Events/ + Listeners/  Order & payment lifecycle
├── Http/
│   ├── Controllers/      Admin · App · Website · Feeds
│   ├── Middleware/       SetLocale, IsAdmin
│   ├── Requests/         Form Request validation
│   └── Resources/        Admin · App · Website serializers
├── Jobs/                 ExtractVideoThumbnailJob (async ffmpeg)
├── Models/               ~50 Eloquent models + Concerns/
├── Rules/                ValidGtin, ValidProductMediaFile, ValidProductVideoUrl
└── Services/             Admin · Website · Cache · Collaborators · Feeds · GiftWheel · Mail ·
                          Push · Shipping · Slug · Points · Uploads
routes/                   api.php → website.php · app.php · admin.php · feeds.php
database/migrations/      Versioned schema
docs/                     API contracts (e.g. product-media-api.md)
tests/                    Pest feature tests
```

---

## Domain Model

- **Catalog** — `Product` (with `product_type`: skin/hair/body), `Brand` (active and indexable flags), `Category` (many-to-many), `ProductMedia`, `SkinType` / `SkinConcern` (with a skin or hair `target`), `ActiveIngredient` (pivot tables link each to products), `SlugRedirect`.
- **Routines** — `Routine`, `RoutineStep`, plus pivots to types and concerns.
- **Customers** — `User`, `Address`, `BeautyProfile`, `WishList`, `Review`, `DeviceToken`.
- **Commerce** — `Cart`/`CartItem`, `Order`/`OrderItem`, `Payment`, `Shipment`, `PromoCode` (with order↔promo pivot).
- **Sourcing** — `Supplier`, `ProductSupplierPrice`.
- **Loyalty & growth** — `Wallet`, `Reward`, `PointsConfig`, `PointsTransaction` (auditable ledger), `GiftWheelPrize` / `GiftWheelSpin`, `Collaborator`, `CollaboratorCommission`, `CollaboratorPayout`.
- **Messaging** — `PushNotification`, `DeviceTokenTopic`, `AdminNotification`.
- **Accounting** — `JournalEntry`/`JournalLine`, `Expense`, `Purchase`/`PurchaseLine`, `SupplierPayment`, `InventoryBalance`/`InventoryMovement`, `OrderCost`, `OrderRevenue`, `CodRemittance`, `FiscalPeriod`.
- **Follow-up** — `CrmContact`, `CrmActivity`, `CrmFollowUp`.
- **Content** — `Blog` + `BlogCategory`, `ContactMessages`, `Setting` (singleton store settings, including the gift-wheel switch).
- **Admin** — separate `Admin` model/guard actor protected by the `is_admin` middleware.

---

## Notable Engineering Details

**Order pricing engine** — `OrderCalculationService` centralizes subtotal, promo validation (active, expiry, usage limit, minimum order value), discount calculation, points redemption and shipping rules (flat fee, free from 2000 EGP). Supports both authenticated and **guest checkout** (rate limited per mobile number, no shared guest password); the mobile typed at checkout is saved as `recipient_phone` for the courier.

**Shipping adapters** — carriers implement `ShippingProvider` and are listed in `config/shipping.php`. An order holds one shipment; a booking with no clear answer from the carrier is stored as `UNKNOWN` so it is never sent twice, and a booked order can no longer be canceled by the customer.

**Points ledger** — `PointsService` earns on `COMPLETED`, reverses on `CANCELED`/`REFUNDED`/`FAILED`, and deducts redemptions once under a row lock (returned on cancel). Rates come from `POINTS_TO_CURRENCY_RATIO` and `MIN_POINTS_TO_REDEEM`.

**Push topics** — `PushTopics` keeps each device on the right topics and re-syncs after the response when an order, address or beauty profile changes; `php artisan push:sync-topics` re-syncs every device.

**Hair/skin split** — `php artisan catalog:split-hair [--apply] [--fix]` classifies existing products, types and concerns (preview by default). The code keeps working before the migration runs.

**Slug generation** — `SlugGenerator` produces clean English and Arabic slugs, de-duplicates repeated segments while preserving meaningful connectors (`anti-aging-and-anti-acne`), and enforces DB length limits and uniqueness.

**Cache versioning** — `SeoLandingCache` stores a single version key; bumping it invalidates every cached SEO landing response at once without scanning keys.

**Product discounts** — time-windowed discounts (`discount_starts_at` / `discount_ends_at`) with a daily scheduled command that clears expired ones.

**Search documents** — `Product::toSearchableArray()` indexes names, SKU, price and related brand/categories/skin types/concerns/ingredients in both languages.

**Secure uploads** — server-side MIME sniffing (not client-supplied types), size/format/quota limits from `config/products.php`, random UUID storage paths. Full contract in [`docs/product-media-api.md`](docs/product-media-api.md).

**Admin dashboard API** — split endpoints (stats, order status breakdown, revenue chart, top products) so the UI loads widgets in parallel; plus Excel user export.

**Scheduled tasks** (`routes/console.php`, Africa/Cairo timezone)
- `06:00` — `products:clear-expired-discounts`
- `06:30` — `feeds:google-merchant`
- `08:00` — `gift-wheel:send-expiry-reminders` (one reminder email per lucky-wheel code, 5 days before it expires; each spin is claimed with `expiry_reminder_sent_at` so it is mailed at most once)
- `10:00` — `crm:daily-summary` (who is waiting for a follow-up, sent only when someone is)

---

## API Overview

| Prefix | Audience | Auth | Examples |
|---|---|---|---|
| `/api/*` | Website | public + Sanctum | `products`, `categories/{slug}`, `brands/{slug}`, `active-ingredients/{slug}`, `skin-concerns/{slug}`, `routines`, `cart`, `orders` (+ `orders/guest`, `/quote`, `/{id}/tracking`), `points`, `gift-wheel/*`, `auth/google`, `beauty-questionnaire`, `beauty-profile`, `wishlist`, collaborator application and dashboard |
| `/api/app/*` | Mobile app | public + Sanctum | same domain, mobile-shaped resources, plus `devices` (FCM token registration) |
| `/api/admin/*` | Admin panel | Sanctum + `is_admin` | CRUD for products, media, orders, shipping, suppliers and sourcing, promo codes, collaborators, routines, gift wheel, push notifications, notifications, blogs, users, settings, dashboard |
| `/feeds/google-merchant/{en\|ar}.xml` | Google Merchant | public | product feed |

Send `Accept-Language: ar` or `en` to select the response language.

---

## Getting Started

**Requirements:** PHP 8.2+, Composer, Node 18+, MySQL (or SQLite). `ffmpeg` is optional (video thumbnails).

```bash
git clone <repo-url> && cd safsafah-laravel
composer setup            # install deps, create .env, key:generate, migrate, build assets
# edit .env: DB credentials, SCOUT_DRIVER, ALGOLIA_APP_ID / ALGOLIA_SECRET
composer dev              # serves the app, queue worker, log tail and Vite together
```

Search defaults to Scout's `collection` driver locally; set `SCOUT_DRIVER=algolia` with credentials for production. To run scheduled tasks, add `* * * * * php artisan schedule:run` to cron.

Other `.env` settings (see `.env.example`): SMTP and `MAIL_QUEUE_STORE_EMAILS` for emails, the FCM service account for push, `SHIPPER_*` / `ARAMEX_*` for shipping, `POINTS_TO_CURRENCY_RATIO` / `MIN_POINTS_TO_REDEEM` for loyalty, and `DB_PERSISTENT` (on by default, reuses MySQL connections so a host's new-connection limit is not hit; set `false` to turn it off). After pulling, run `php artisan migrate --force`.

### Testing & code style

```bash
composer test             # Pest feature & unit tests
./vendor/bin/pint         # format code
```

Pest feature tests cover admin authentication, SEO landing pages and slug de-duplication/redirects, cart and orders, points, the gift wheel, collaborators, routines, push notifications, mail, the hair/skin split, catalog filters and server-error regressions.

---

## What this project demonstrates

- Designing a multi-client API with clean separation of concerns
- Service-layer architecture, events/listeners and enums in modern Laravel
- Internationalization (RTL/Arabic + English) at the data, routing and message level
- SEO and marketing integrations (Merchant feeds, landing pages, structured content)
- Search integration, queues, scheduling, caching strategies and secure file handling
- Integrations behind clean interfaces: carriers (adapter pattern), FCM without an SDK, Google sign-in, transactional email
- Business rules done carefully: points ledger, commission accrual, single-use codes, idempotent reminders
- Test-backed development with Pest
