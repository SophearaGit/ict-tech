# Storefront polish (item 5 of the trust-and-shopping pass) — short design

Approved by the owner in conversation on 2026-12-05 ("continue" after the design was laid out).

## Intent
Finish the last item of the owner's first-pass review: make the customer path cleaner and clearer. Items 1–4
(brand/year, contact email + privacy policy, shop page, product photos) are already built on
`storefront-trust-pass`; product cards already link to `/product/{id}`.

## Goals
- Admin is no longer in the public header menu or the phone menu.
- A guest who is sent to sign in from Favorites is told why.
- Visible copy errors and dead `#` links are gone.

## Non-goals / anti-goals
- No new About page, no invented content. No change to admin login, its route, or any credentials.
- Not touching the Telegram numbers' digits (only the owner knows the right ones).

## Approaches
Only one sensible way: small, local edits to the layout, the account page and the favorites entry points.
Rejected: keeping a discreet "Staff" footer link (still public; the owner can bookmark `/admin/login`).

## Design
1. `layouts/app.blade.php`: drop the Admin entry from `$navLinks` (feeds both the header and the phone menu).
   `/admin/login` is unchanged.
2. Favorites gate: a guest sent to sign in from Favorites (the `/favorites` redirect, or a heart tap) lands on
   `/account?redirect=…&reason=favorites`; the account page shows "Sign in to see and save your favorites."
   only for `reason=favorites` on the login view. Heart-tap toast uses the same wording.
3. Copy: fix "…best place to buy product ?", "See our gadgets ? →", and the contact intro sentence.
4. Dead links: remove the footer "About" link and the hero "Our Story" button; the Contact page's Telegram numbers
   stay as plain text (no link to `#`).

## Calls I made (owner can overrule)
- `reason` is whitelisted (`favorites` only), never echoed from the URL.
- Contact intro wording: "Questions about a product, an order or a spec? We reply within 24 hours."
- Heart-tap redirect keeps going back to the page the guest was on.

## Open for the owner (not code)
The contact email is `ICTCenter@gmail.com` (`SHOP_EMAIL`); the repo says the owner confirmed it on 2026-12-04, but an
earlier note of mine said it was unconfirmed, so it is worth one more look. Also: real photos; the four tiles for
products the shop doesn't sell; the "15% off" pop-up with no discount behind it.
