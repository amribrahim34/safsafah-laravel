# Admin: create an order for a customer

## Intent
The store owner takes orders on WhatsApp and wants to record them as real orders, so they
appear with the other orders, in the customer's history and in the accounts.

## Goals
- A "New order" screen in the admin panel, backed by new admin API endpoints.
- Customer by mobile, name and address. An existing number shows that customer and their saved addresses.
- Mobile numbers are converted to the local `01…` form (`+20 10…` must not create a second account).
- Products: search, add, set quantities.
- Price calculated like the website, with an optional promo code. The admin can edit the
  shipping fee and add a manual discount. Product prices stay fixed.
- Payment: cash on delivery (default) or online.
- The order starts PENDING and opens on its order page. The usual new-order notification and
  store email go out; a customer with a real email gets a confirmation.

## Non-goals
Editing product prices, editing existing orders, redeeming loyalty points, changing website checkout.

## Approaches
1. **Admin endpoint reusing the website's price calculation and guest-account rule (picked).**
   One source of truth for prices; admin-only options stay out of the public endpoint.
2. Admin panel calls the public guest-order endpoint. No backend work, but no price edits,
   it is rate limited and it returns a customer login token.
3. Separate admin-only calculation. Free to diverge, and would drift from website prices.

## Left to the builder
Endpoint shapes, screen layout, validation messages.
