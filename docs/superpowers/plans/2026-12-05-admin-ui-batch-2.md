# Admin UI polish, Batch 2 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One price format, per-page search with the right hint, a Products badge that explains itself, empty categories marked in the admin and hidden from the shop menu, and a grouped, labelled admin sidebar.

**Architecture:** Same as Batch 1: the admin is drawn by plain JS (`public/assets/js/admin.js`, `analytics.js`, `categories.js`) into `resources/views/admin-view.blade.php`; pure helpers are checked in Node through `tests/js/support.mjs` (run by `StorefrontScriptsTest`), page markup and the shop by PHPUnit. The one server change is a new `ShopCategories::shoppable()` used by the shop menu and tabs.

**Tech Stack:** Laravel (PHP 8.5), Blade, plain browser JS, Node 24, PHPUnit on SQLite in memory.

**Spec:** `docs/superpowers/specs/2026-12-05-admin-ui-polish-design.md` (approved by the owner 2026-12-05). Batch 1 (header actions, tables, confirmation dialog) is built; this plan assumes it.

## Global Constraints

- Work in `C:\Users\Dell\ict-tech\backend\`; run `php vendor/bin/phpunit` there and `node tests/js/<file>.test.mjs` for one script check. Check line endings with `file` before editing; keep each file's endings.
- No commits and no pushes until the owner asks. Never touch admin accounts, passwords or sign-in.
- Look: keep the light background and purple accent; no new colours, libraries or fonts; every new element needs its `dark:` classes. Every value from the database goes through `escapeHtml` / `escapeAttr`.
- Money: `formatMoney(value)` = `$` + thousands separators (en-US); cents only when the amount has cents, then always two digits (`$79,906`, `$1,299.50`, `$0`); a numeric string such as `"79906.00"` counts as its number; anything that is not a number reads `$0`.
- Search text (verbatim): Products `Search products, brands, categories…`; Orders `Search orders, customers, items…`. The box shows only on Products and Orders, each page keeps its own text, and text typed on one never filters the other.
- Badge: `N to restock` where N = low + out-of-stock products; tooltip and screen-reader text `A low stock, B out of stock`; hidden at 0.
- Empty-category tags (admin Categories table, a category with 0 products): `No products yet`, and when it is ON also `Hidden from shop until it has a product`. In the shop a category appears in the Shop menu, the phone menu and the category tabs only when it is ON and has at least one product of an ON brand (`Product::visible()`); `ShopCategories::active()` and `find()` do NOT change (the home tiles and direct category addresses depend on them).
- Sidebar groups, in order: Overview (Dashboard, View shop), Catalog (Products, Add product, Brands, Categories), Sales (Orders, Sales report), Inbox (Messages), Team (Admins, owners only; no heading for staff). Item ids, `onclick`s and the badge position (inside the Products button, before `nav-add`) stay as they are.

## Review Focus

- `formatMoney` with a numeric string, a float sum (`0.1 + 0.2`), a million, zero, a negative, `null`/`undefined`/`NaN` (Task 1).
- Typing on Products, opening Orders, and coming back: Orders is unfiltered and Products still has its own text (Task 2).
- A category whose products all belong to a switched-off brand disappears from the shop menu but the admin shows no "No products yet" tag, because the admin count includes those products; this is a stated limit, not a bug (Task 4 test pins the shop side).
- The home tiles still link to a category that is ON but empty (Task 4).
- A staff admin's sidebar has no Team heading and no Admins item (Task 6).

---

### Task 1: One price format everywhere in the admin

**Files:**
- Modify: `public/assets/js/admin.js` (new `formatMoney`; the dashboard "recent products" row, the Products row and the Orders total use it instead of `$${p.price}` / `$${Number(o.total).toFixed(2)}`)
- Modify: `public/assets/js/analytics.js` (`formatAnalyticsMoney(amount)` keeps its name and callers, its body returns `formatMoney(amount)`)
- Modify: `resources/views/admin-view.blade.php` (initial `$0.00` placeholders read `$0`)
- Create: `tests/js/admin-money.test.mjs`

**Interfaces:**
- Produces: `formatMoney(value: number | string | null | undefined): string`.

- [ ] **Step 1: Write the failing test** `admin-money.test.mjs`: `formatMoney` gives `79906` → `$79,906`, `'79906.00'` → `$79,906`, `1299.5` → `$1,299.50`, `0` → `$0`, `12` → `$12`, `0.1 + 0.2` → `$0.30`, `1234567.891` → `$1,234,567.89`, `-5` → `-$5`, and `null`, `undefined`, `NaN`, `'abc'` → `$0`; `formatAnalyticsMoney(1234.5)` (with `formatMoney` in the context) → `$1,234.50` and `(2500)` → `$2,500`; the source of `admin.js` no longer contains `$${p.price}` or `.toFixed(2)` in the Orders total.
- [ ] **Step 2: Run:** `node tests/js/admin-money.test.mjs`. Expected: FAIL (`function formatMoney() was not found`).
- [ ] **Step 3: Implement** `formatMoney` (round to cents first, then group) in `admin.js`, use it at the three call sites, delegate in `analytics.js`, change the blade placeholders.
- [ ] **Step 4: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|Admin'`. Expected: PASS.

### Task 2: Search per page, with the right hint

**Files:**
- Modify: `public/assets/js/admin.js` (replace the shared `searchQ` with `productsQ` and `ordersQ`; `narrowByBrandAndSearch`, `renderHistoryTable`, `filterTable`, `showView`)
- Modify: `resources/views/admin-view.blade.php` (the `#topbar-search` box: drop `md:flex`, start `hidden`; the input keeps `id="table-search"`)
- Create: `tests/js/admin-search.test.mjs`
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Produces: `searchHintFor(view: string): string | null` (the verbatim hints for `products` and `history`, `null` elsewhere); `updateSearchBox(view: string): void` (shows or hides `#topbar-search` with the `hidden`/`flex` classes, sets `#table-search`'s placeholder and puts that page's own saved text in it); `filterTable(q: string): void` (stores `q` for `currentView` only and re-draws only that page's table). `showView` calls `updateSearchBox(view)` instead of toggling `hidden` itself.

- [ ] **Step 1: Write the failing tests:** `searchHintFor` for all nine views; typing `"acme"` on `products` filters only the Products draw (`renderProductsTable` called, `renderHistoryTable` not) and `ordersQ` stays empty; after `updateSearchBox('history')` the input is empty and shows the Orders hint, and after `updateSearchBox('products')` it shows `acme` again; `updateSearchBox('brands')` gives the box `hidden` and not `flex`. `AdminViewTest::test_the_search_box_is_not_forced_visible_by_a_wide_screen_class`: the `#topbar-search` tag contains no `md:flex`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_search_box_is_not_forced_visible'`. Expected: FAIL.
- [ ] **Step 3: Implement** per the Interfaces; every other reader of the old `searchQ` moves to the page's own variable.
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 3: The Products badge explains itself

**Files:**
- Modify: `public/assets/js/admin.js` (`updateLowBadge`; new pure `lowBadgeInfo`)
- Modify: `resources/views/admin-view.blade.php` (`#low-stock-badge` colours: `bg-amber-100 text-amber-800` with `dark:bg-amber-500/20 dark:text-amber-200`; white on amber fails contrast once it holds words)
- Create: `tests/js/admin-badge.test.mjs`
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Produces: `lowBadgeInfo(list: Array<{qty: number}>): { count: number, low: number, out: number, text: string, detail: string }` (`text` = `N to restock`, `detail` = `A low stock, B out of stock`); `updateLowBadge(): void` writes `text`, a `title` of `detail` and a visually hidden `detail` for screen readers, and hides the badge at 0. The badge stays inside the Products button before `nav-add`.

- [ ] **Step 1: Write the failing tests:** 5 low + 3 out → `8 to restock` and `5 low stock, 3 out of stock`; 1 low → `1 to restock`; none → count 0; `updateLowBadge` with those products sets the text and `title` and shows it, with none hides it; the badge's `title`/text never contains the product names. `AdminViewTest::test_the_products_badge_has_readable_colours`: the badge tag has `text-amber-800` and no `text-white`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_products_badge_has_readable_colours'`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 4: The shop menu lists only categories that have products

**Files:**
- Modify: `app/Support/ShopCategories.php` (new `shoppable()`)
- Modify: `app/Providers/AppServiceProvider.php` (the layout's `shopCategories` uses `shoppable()`)
- Modify: `app/Http/Controllers/ShopController.php` (both `'categories' => ...` entries use `shoppable()`)
- Test: `tests/Feature/ShopCategoriesTest.php`, `tests/Feature/ShopNavigationTest.php`

**Interfaces:**
- Produces: `ShopCategories::shoppable(): Illuminate\Support\Collection` (same row shape as `active()`: categories that are ON and have at least one `Product::visible()` product, in creation order). `active()` and `find()` are untouched.

- [ ] **Step 1: Write the failing tests** (in `ShopCategoriesTest`, using `makeProduct`/`makeBrand`): an ON category with no product is absent from the home page menu links, the shop `viewData('categories')` and the phone menu (both read the same list); it appears once it has a product of an ON brand; it disappears again when that brand is switched off; `/shop/<its slug>` still answers 200; the home tile resolution in `HomePromoLinksTest` still passes unchanged.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'ShopCategoriesTest|ShopNavigationTest|HomePromoLinksTest'`. Expected: the new tests FAIL, and some existing tests that assumed empty categories in the menu or tabs FAIL too (e.g. `test_the_menu_and_tabs_come_from_the_database`, `test_the_tabs_list_the_categories_that_are_on_under_their_current_names`): that is the rule changing.
- [ ] **Step 3: Implement** `shoppable()` (one query for the distinct categories of `Product::visible()`), switch the three callers, then update each existing test that fails only because its categories have no product: give them a product, change nothing else, and ledger which tests you touched.
- [ ] **Step 4: Run:** `php vendor/bin/phpunit`. Expected: all green.

### Task 5: Empty categories are marked in the admin

**Files:**
- Modify: `public/assets/js/categories.js` (`renderCategoriesTable`)
- Create: `tests/js/admin-categories.test.mjs`

**Interfaces:**
- Consumes: the Categories JSON already carries `productCount`.
- Produces: `emptyCategoryTagsHtml(c: {isActive: boolean, productCount: number}): string` (pure; empty string when `productCount > 0`), used inside the name cell.

- [ ] **Step 1: Write the failing tests:** a category with `productCount` 0 and ON gets both tags (`No products yet`, `Hidden from shop until it has a product`); OFF with 0 gets only `No products yet`; with 1 or more products no tag; `renderCategoriesTable` puts the tags in the row of an empty category only; hostile category names stay inert (`problems(html)` empty).
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter StorefrontScriptsTest`. Expected: FAIL.
- [ ] **Step 3: Implement** with the small tag style already used for `Off` (grey pill, `dark:` classes).
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 6: A grouped, labelled sidebar, then the whole check

**Files:**
- Modify: `resources/views/admin-view.blade.php` (sidebar nav and the bottom block; `.nav-item.active` gets `box-shadow: inset 3px 0 0 #6366f1`)
- Test: `tests/Feature/AdminViewTest.php`

- [ ] **Step 1: Write the failing tests:** `test_the_sidebar_is_grouped_and_labelled`: for an owner the headings `Overview`, `Catalog`, `Sales`, `Inbox`, `Team` appear in that order and the item texts `Dashboard`, `View shop`, `Products`, `Add product`, `Brands`, `Categories`, `Orders`, `Sales report`, `Messages`, `Admins` sit under them in order; every `id="nav-..."` and `showView('...')` the earlier tests rely on is still there; the bottom block has the visible texts `My password` and `Log out` (not only a `title`), `id="mypw-btn"` with `onclick="openMyPassword()"` and a POST form to the logout route. `test_staff_see_no_team_heading`: a staff admin's page has no `Team` heading and no `id="nav-admins"`. The light-mode CSS for `.nav-item.active` contains `inset 3px 0 0`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'test_the_sidebar_is_grouped_and_labelled|test_staff_see_no_team_heading'`. Expected: FAIL.
- [ ] **Step 3: Implement** the headings (small caps grey, readable in both themes), the renamed items, and the bottom block: the name/role row, then two full-width text buttons with their icons.
- [ ] **Step 4: Run the whole suite:** `php vendor/bin/phpunit` and `php vendor/bin/pint --test` on the PHP files touched. Expected: all green.
- [ ] **Step 5: Look at it** like Batch 1 (scratch page from the real `/admin/view` rendered for a throwaway owner in in-memory SQLite, fake data, headless Chrome at 1280, 1000 and 390 px, light and dark): sidebar groups and the active bar, the badge text, one price with a thousand separator, the search box present on Products and Orders and absent elsewhere, the Categories table tags. Say plainly that real clicks were not tested. Leave everything uncommitted.
