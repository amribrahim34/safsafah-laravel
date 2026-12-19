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
- **Personalized beauty experience** — a *beauty profile* questionnaire (skin type, skin concerns) links users to products tagged with skin types, concerns and **active ingredients**.
- **SEO-driven catalog** — dedicated landing pages for categories, brands, active ingredients and skin concerns (meta fields, FAQs, routines, "pairs well with / avoid mixing with"), with a versioned cache for cheap bulk invalidation.
- **Google Merchant Center feeds** — scheduled generation of XML/TSV product feeds per locale, with GTIN validation.
- **Loyalty & promotions** — points ledger with configurable earning rules, wallet, rewards, and promo codes (usage limits, expiry, minimum order value).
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
├── Console/Commands/     Scheduled jobs (discount expiry, Merchant feed generation)
├── Enums/                Order status, points rules/sources/types
├── Events/ + Listeners/  Order & payment lifecycle
├── Http/
│   ├── Controllers/      Admin · App · Website · Feeds
│   ├── Middleware/       SetLocale, IsAdmin
│   ├── Requests/         Form Request validation
│   └── Resources/        Admin · App · Website serializers
├── Jobs/                 ExtractVideoThumbnailJob (async ffmpeg)
├── Models/               ~35 Eloquent models + Concerns/
├── Rules/                ValidGtin, ValidProductMediaFile, ValidProductVideoUrl
└── Services/             Admin · Website · Cache · Feeds · Slug · Points · Uploads
routes/                   api.php → website.php · app.php · admin.php · feeds.php
database/migrations/      Versioned schema (≈50 migrations)
docs/                     API contracts (e.g. product-media-api.md)
tests/                    Pest feature tests
```

---

## Domain Model

- **Catalog** — `Product`, `Brand`, `Category` (many-to-many), `ProductMedia`, `SkinType`, `SkinConcern`, `ActiveIngredient` (pivot tables link each to products).
- **Customers** — `User`, `Address`, `BeautyProfile`, `WishList`, `Review`.
- **Commerce** — `Cart`/`CartItem`, `Order`/`OrderItem`, `Payment`, `PromoCode` (with order↔promo pivot).
- **Loyalty** — `Wallet`, `Reward`, `PointsConfig`, `PointsTransaction` (auditable ledger).
- **Content** — `Blog` + `BlogCategory`, `ContactMessages`, `Setting` (singleton store settings).
- **Admin** — separate `Admin` model/guard actor protected by the `is_admin` middleware.

---

## Notable Engineering Details

**Order pricing engine** — `OrderCalculationService` centralizes subtotal, promo validation (active, expiry, usage limit, minimum order value), discount calculation, and shipping rules (flat fee with a free-shipping threshold). Supports both authenticated and **guest checkout**.

**Slug generation** — `SlugGenerator` produces clean English and Arabic slugs, de-duplicates repeated segments while preserving meaningful connectors (`anti-aging-and-anti-acne`), and enforces DB length limits and uniqueness.

**Cache versioning** — `SeoLandingCache` stores a single version key; bumping it invalidates every cached SEO landing response at once without scanning keys.

**Product discounts** — time-windowed discounts (`discount_starts_at` / `discount_ends_at`) with a daily scheduled command that clears expired ones.

**Search documents** — `Product::toSearchableArray()` indexes names, SKU, price and related brand/categories/skin types/concerns/ingredients in both languages.

**Secure uploads** — server-side MIME sniffing (not client-supplied types), size/format/quota limits from `config/products.php`, random UUID storage paths. Full contract in [`docs/product-media-api.md`](docs/product-media-api.md).

**Admin dashboard API** — split endpoints (stats, order status breakdown, revenue chart, top products) so the UI loads widgets in parallel; plus Excel user export.

**Scheduled tasks** (`routes/console.php`, Africa/Cairo timezone)
- `06:00` — `products:clear-expired-discounts`
- `06:30` — `feeds:google-merchant`
- `08:00` — `gift-wheel:send-expiry-reminders` (one reminder email per lucky-wheel code, 5 days before it expires)

---

## API Overview

| Prefix | Audience | Auth | Examples |
|---|---|---|---|
| `/api/*` | Website | public + Sanctum | `products`, `categories/{slug}`, `brands/{slug}`, `active-ingredients/{slug}`, `skin-concerns/{slug}`, `cart`, `orders`, `beauty-profile`, `wishlist` |
| `/api/app/*` | Mobile app | public + Sanctum | same domain, mobile-shaped resources |
| `/api/admin/*` | Admin panel | Sanctum + `is_admin` | CRUD for products, media, orders, promo codes, blogs, users, settings, dashboard |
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

### Testing & code style

```bash
composer test             # Pest feature & unit tests
./vendor/bin/pint         # format code
```

Tests cover admin authentication, SEO landing pages, catalog SEO pages and slug de-duplication.

---

## What this project demonstrates

- Designing a multi-client API with clean separation of concerns
- Service-layer architecture, events/listeners and enums in modern Laravel
- Internationalization (RTL/Arabic + English) at the data, routing and message level
- SEO and marketing integrations (Merchant feeds, landing pages, structured content)
- Search integration, queues, scheduling, caching strategies and secure file handling
- Test-backed development with Pest
