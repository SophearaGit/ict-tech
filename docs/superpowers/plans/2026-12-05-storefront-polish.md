# Storefront polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Take Admin out of the public menus, explain the Favorites sign-in gate, and remove the visible copy errors and dead `#` links.

**Architecture:** Small edits to existing Blade views and `script.js`; one new PHPUnit feature test file pins all of it. The Favorites notice is rendered by the server (testable, survives the account card's login/register view switches) and only for the whitelisted value `reason=favorites`.

**Tech Stack:** Laravel (PHP 8.5), Blade, plain JS, PHPUnit (SQLite in memory, `RefreshDatabase`).

**Spec:** `docs/superpowers/specs/2026-12-05-storefront-polish-design.md`

## Global Constraints

- All paths are under `C:\Users\Dell\ict-tech\backend\`; run tests from there: `php vendor/bin/phpunit --filter StorefrontPolishTest`.
- Working copies are CRLF: the Edit tool's multi-line matches fail. Edit with a small Python script (read with `newline=''`, normalise to `\n`, assert each replacement matches exactly once, write back with `\r\n`).
- No commits and no push: the owner asks for those. Do not stage anything.
- Never touch admin login, its route, or any credentials. Do not change the Telegram digits.
- `reason` is whitelisted (`favorites` only) and never echoed from the URL.
- Exact copy: favorites notice and heart toast = `Sign in to see and save your favorites.`; contact intro = `Questions about a product, an order or a spec? We reply within 24 hours.`; home heading ends `…the best place to buy products?`; home link text `See our gadgets →`.

## Review Focus

- A guest asking for `/favorites` as JSON still gets 401 JSON, not a redirect (Task 2).
- `?reason=` with markup or any other value shows no notice and echoes nothing (Task 2).
- A signed-in customer opening `/account?reason=favorites` sees no "Sign in" notice (Task 2).
- The phone menu, which shares the nav list with the header, has no Admin either (Task 1).
- The Telegram numbers stay visible as text after their dead link goes (Task 3).

---

### Task 1: Admin out of the public menus

**Files:**
- Modify: `resources/views/layouts/app.blade.php:129` (delete the `['label' => 'Admin', …]` entry of `$navLinks`; the header and the phone menu both loop over it)
- Create: `tests/Feature/StorefrontPolishTest.php` (class `Tests\Feature\StorefrontPolishTest`, traits `MakesShopData, RefreshDatabase`, like `StoreDetailsTest`)

- [ ] **Step 1: Write the failing test** `test_no_public_page_links_to_the_admin_login` in `StorefrontPolishTest`: for each of `/`, `/shop`, `/contact`, `/privacy`, `/account` assert the HTML does not contain `route('admin-login')`'s URL (`assertStringNotContainsString(route('admin-login'), $html, "$url links to the admin login")`), and that `/admin/login` itself still answers 200.
- [ ] **Step 2: Run it:** `php vendor/bin/phpunit --filter test_no_public_page_links_to_the_admin_login`. Expected: FAIL naming `/` (menu link).
- [ ] **Step 3: Delete the Admin entry from `$navLinks`.** If the test then names another page, remove that link too.
- [ ] **Step 4: Run it again.** Expected: PASS.

### Task 2: The Favorites sign-in gate says why

**Files:**
- Modify: `app/Http/Controllers/FavoriteController.php` (`index()` guest redirect: add `'reason' => 'favorites'` to the `route('account', …)` parameters; the JSON 401 branch stays)
- Modify: `public/assets/js/script.js:104-110` (`promptSignIn()`: toast text becomes the exact favorites sentence; the redirect URL becomes `` `/account?redirect=${encodeURIComponent(page)}&reason=favorites` ``)
- Modify: `resources/views/account.blade.php` (between the logo block and `#account-card`: `@if (request('reason') === 'favorites' && ! auth()->check())` a `<p role="status">` with the exact sentence, classes like the `authMsg` info box: `text-sm rounded-xl px-4 py-2.5 mb-4 bg-indigo-50 text-indigo-700 border border-indigo-100`)
- Test: `tests/Feature/StorefrontPolishTest.php`

- [ ] **Step 1: Write the failing tests:**
  - `test_a_guest_opening_favorites_is_sent_to_sign_in_with_the_reason`: `get('/favorites')->assertRedirect(route('account', ['redirect' => '/favorites', 'reason' => 'favorites']))`.
  - `test_a_guest_asking_for_favorites_as_json_still_gets_a_401`: `getJson('/favorites')->assertStatus(401)->assertExactJson(['ok' => false, 'error' => 'Please sign in.'])`.
  - `test_the_sign_in_page_explains_why_only_for_the_favorites_gate`: guest `/account?reason=favorites` contains the sentence; `/account`, `/account?reason=other` and `/account?reason=<script>alert(1)</script>` do not contain it, and the last one does not contain `<script>alert(1)</script>` either; a `makeCustomer()` acting user on `/account?reason=favorites` does not see it.
  - `test_the_heart_tap_sends_a_guest_to_sign_in_with_the_same_reason`: read `public_path('assets/js/script.js')`; assert it contains `&reason=favorites` and the exact sentence.
- [ ] **Step 2: Run them:** `php vendor/bin/phpunit --filter StorefrontPolishTest`. Expected: the four new tests FAIL, Task 1's passes.
- [ ] **Step 3: Make the three edits above.**
- [ ] **Step 4: Run them.** Expected: all PASS. Then `php vendor/bin/phpunit --filter 'Favorites|StoreDetails|CustomerAccountSecurity'` stays green.

### Task 3: Copy errors and dead links

**Files:**
- Modify: `resources/views/home.blade.php` (line 101-103: delete the `Our Story` anchor; line 155: heading ends `buy products?`; line 383: `See our gadgets →`)
- Modify: `resources/views/contact.blade.php` (line 12: intro sentence; lines 44-49: the `<a href="#">` around the `<ul>` becomes a plain `<ul class="text-gray-400 text-sm mt-0.5">`, same two `<li>` numbers unchanged)
- Modify: `resources/views/partials/footer.blade.php:8` (delete the `About` link)
- Test: `tests/Feature/StorefrontPolishTest.php`

- [ ] **Step 1: Write the failing tests:**
  - `test_visible_copy_has_no_stray_question_marks_and_the_contact_intro_reads_properly`: `/` lacks `buy product ?` and `gadgets ?`, contains `buy products?` and `See our gadgets →`; `/contact` contains the exact contact intro and lacks `spec of tech`.
  - `test_no_public_page_has_a_link_that_goes_nowhere`: for `/`, `/shop`, `/contact`, `/privacy`, strip `<script>`/`<style>` blocks like `StoreDetailsTest` does and assert no `href="#"`; assert `/` lacks `Our Story` and its footer lacks `>About<`.
  - `test_the_telegram_numbers_stay_visible_as_plain_text`: `/contact` contains `092 702 175` and `096 287 5270`, and matches no `<a …>` wrapping either number (`assertDoesNotMatchRegularExpression('~<a\b[^>]*>(?:(?!</a>).)*0\d\d \d{3} \d{3,4}~s', $html)`).
- [ ] **Step 2: Run them.** Expected: the first two FAIL, the third FAILS on the link.
- [ ] **Step 3: Make the edits above.**
- [ ] **Step 4: Run the whole suite:** `php vendor/bin/phpunit`. Expected: all green (report any failure that predates this work separately). Run `php vendor/bin/pint --test tests/Feature/StorefrontPolishTest.php app/Http/Controllers/FavoriteController.php`: the controller's old constructor flag is not mine.
- [ ] **Step 5: Look at it.** Headless Chrome screenshots of `/`, `/contact` and `/account?reason=favorites&redirect=/favorites` at desktop width and in a 390 px iframe (see the setup notes); confirm the notice shows once, the menus have no Admin, and nothing looks broken. Leave everything uncommitted.
