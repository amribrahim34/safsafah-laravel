# Admin Manual Order Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The admin can record a WhatsApp order for a customer as a real order.

**Architecture:** A `ManualOrderService` in Laravel reuses `OrderCalculationService` for prices and the guest-checkout account rule, exposed under `/api/admin/orders`. The admin SPA gets one "New order" page at `/orders/new`.

**Tech Stack:** Laravel + Pest (sqlite in memory); React 19, TanStack Query, react-hook-form not required, Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-22-admin-manual-order-design.md`

## Global Constraints
- Repos: `safsafah-laravel` and `../safsafah-admin`. Work on `main`; no branches.
- Admin UI text is Arabic, `dir="rtl"`, using the existing `AppInput`, `AppSelect`, `AppButton`.
- Product prices are never editable. No loyalty-point redemption. Public checkout behaviour unchanged.
- Order starts `PENDING`; payment `CASH_ON_DELIVERY` (default) or `ONLINE`, payment status `PENDING`.

## Review Focus
1. Existing account saved as `+2010…` or `2010…`: the same account is used, not a new one.
2. Manual discount larger than subtotal + shipping − automatic discount: rejected, not clamped to zero.
3. The same product sent twice: one order line with the summed quantity.
4. Unusable promo code: nothing is created, not even the customer account.
5. Save pressed twice: only one order (button disabled while saving; checked by hand in Task 3).

---

### Task 1: Mobile normalisation

**Files:** Create `app/Support/EgyptianMobile.php`; Test `tests/Unit/EgyptianMobileTest.php`

**Interfaces:** Produces `EgyptianMobile::normalize(?string $raw): ?string` (returns `01XXXXXXXXX` or null) and `EgyptianMobile::variants(string $local): array` (`01…`, `+201…`, `201…`, `00201…`).

- [ ] **Step 1: Failing test**
```php
test('it reads the forms WhatsApp pastes', fn (string $raw) =>
    expect(EgyptianMobile::normalize($raw))->toBe('01012345678'))
    ->with(['01012345678', '+20 101 234 5678', '00201012345678', '201012345678', '+20-101-234-5678', '٠١٠١٢٣٤٥٦٧٨', "\u{202A}+20 10 12345678\u{202C}"]);

test('it rejects what is not an Egyptian mobile', fn (?string $raw) =>
    expect(EgyptianMobile::normalize($raw))->toBeNull())
    ->with([null, '', '0101234567', '0223456789', '+966501234567']);
```
- [ ] **Step 2:** `php artisan test --filter=EgyptianMobile` → FAIL (class not found)
- [ ] **Step 3:** Implement. Map Arabic-Indic digits, strip every non-digit, drop leading `00`, then `20` → `0`; accept `/^01[0125]\d{8}$/`.
- [ ] **Step 4:** Same command → PASS
- [ ] **Step 5:** Commit "Add Egyptian mobile normalisation"

### Task 2: Admin endpoints

**Files:**
- Create `app/Services/Admin/ManualOrderService.php`, `app/Http/Requests/Admin/ManualOrderQuoteRequest.php`, `app/Http/Requests/Admin/StoreManualOrderRequest.php`
- Modify `app/Http/Controllers/Admin/OrderController.php`, `routes/admin.php` (new routes go above `apiResource('orders')`, which already routes POST to the missing `store`)
- Test `tests/Feature/Admin/ManualOrderTest.php`

**Interfaces:**
- Consumes: `EgyptianMobile`, `OrderCalculationService::calculate(Collection, ?PromoCode)`, `EmailAddress::guestPlaceholder`.
- Produces (all behind `auth:sanctum`, `is_admin`):
  - `GET admin/orders/customer?mobile=` → `{mobile, customer: {id,name,email,mobile,addresses:[{id,name,details,notes}]} | null}`
  - `POST admin/orders/quote` `{items:[{product_id,quantity}], promo_code?, shipping?, manual_discount?}` → `{subtotal, discount, manual_discount, shipping, default_shipping, total}` (`discount` = automatic only)
  - `POST admin/orders` = quote body + `{mobile, name, address_id? | address, notes?, payment_method}` → 201 `OrderResource`
- Rules: `shipping`, `manual_discount` nullable numeric min 0; `shipping` null means the website's fee; `quantity` integer min 1; `items` min 1; `address` required without `address_id`; `address_id` must belong to that customer; invalid mobile → 422 on `mobile`.
- Order row: `discount` = automatic + manual; `recipient_phone` = normalised mobile; existing account's name and email are never changed.

- [ ] **Step 1: Failing tests** (authenticate with `Sanctum::actingAs(Admin::factory()->create())`; product price 500)
  - `creates a pending order with its items, payment and customer`: 2 units → subtotal 1000, shipping 50, total 1050; status PENDING; payment CASH_ON_DELIVERY / PENDING / 1050; user mobile `01012345678` from input `+20 101 234 5678`.
  - `applies the edited shipping and manual discount`: shipping 0, manual_discount 100 → total 900, `discount` 100; quote returns the same figures and creates nothing.
  - `applies a promo code and counts its use`: 10% code → discount 100, total 950, `times_used` 1.
  - `reuses an account saved with the country code`: user mobile `+201012345678` → `User::count()` 1, name unchanged.
  - `uses a saved address` and `refuses another customer's address` (422 `address_id`, no order).
  - `refuses a discount bigger than the order`: manual_discount 2000 → 422 `manual_discount`, no order.
  - `merges repeated products`: same product twice → one item, quantity 2.
  - `creates nothing for an unusable promo code`: inactive code → 422, `User::count()` 0.
  - `dispatches OrderCreated once` (`Event::fake([OrderCreated::class])`).
  - `looks up a customer by any mobile form`; unknown → `customer` null.
  - `is closed to customers`: `Sanctum::actingAs(User::factory()->create())` → 403 or 401, no order.
- [ ] **Step 2:** `php artisan test --filter=ManualOrderTest` → FAIL
- [ ] **Step 3:** Implement `ManualOrderService::findCustomer(string $mobile): ?User`, `quote(array $data): array`, `create(array $data): Order`. Check totals before creating the account; inside one transaction lock the promo code, create account/address/order/items/payment (mirror `GuestOrderService::create`), dispatch `OrderCreated` after commit. No token.
- [ ] **Step 4:** `php artisan test --filter=ManualOrderTest` → PASS; `php artisan test` → no new failures
- [ ] **Step 5:** Commit "Let admins create orders for customers"

### Task 3: "New order" screen (`../safsafah-admin`)

**Files:** Modify `src/services/orderService.ts`, `src/pages/Orders/AllOrders.tsx`, `src/App.tsx`; Create `src/pages/Orders/NewOrder.tsx`, `src/pages/Orders/OrderProductPicker.tsx`

**Interfaces:**
- Consumes: Task 2 endpoints; `getProducts(1, search)` from `productService`.
- Produces: `findCustomer(mobile)`, `quoteOrder(payload)`, `createOrder(payload)` in `orderService`; `OrderProductPicker({ lines, onChange })` with `lines: {product_id, name, price, quantity}[]`.

- [ ] **Step 1:** Add the three service functions and types.
- [ ] **Step 2:** Picker: debounced search (`useDebounce`), add, quantity, remove; adding an existing line raises its quantity.
- [ ] **Step 3:** Page: mobile (lookup on blur; fills name, offers saved addresses or a new one), address, notes, picker, promo code, shipping (placeholder = default fee), manual discount, payment, totals from `quoteOrder`. Save is disabled while saving or while the quote is stale or failed; server messages shown. On success invalidate `['orders']` and go to `/orders/:id`.
- [ ] **Step 4:** Route `/orders/new` above `/orders/:id`; "طلب جديد" button in `AllOrders` (and give the existing refresh button a refresh icon instead of the plus).
- [ ] **Step 5:** `npm run build` → success; `npx eslint src/pages/Orders src/services/orderService.ts` → no errors.
- [ ] **Step 6:** Run both apps against the local database, create one order in the browser, double-press Save, confirm one order with the quoted total.
- [ ] **Step 7:** Commit "Add the new order screen"
