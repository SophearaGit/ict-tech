# Admin UI polish — design

Status: written 2026-12-05 from the owner's pasted six-item review; **awaiting the owner's approval of this document**.
Picks the owner made in conversation: two batches in their suggested order; empty categories are marked in the
admin AND hidden from the shop menu (my recommendation, accepted with "yes").

## Intent and why
The admin should feel predictable: each page offers the action that belongs to it, tables stay usable at about
1000 px (the fixed 256 px sidebar leaves ~740 px), nothing destructive happens on a single click, and small
confusing details are removed. The owner asked to keep the light background and the purple accent and to add no
visual clutter.

## Goals
1. The header button matches the page.
2. Products, Admins and Brands tables work at narrower widths: fewer columns, bigger tap targets, rare actions under
   a **More** menu, stacked cards on phones.
3. Bulk Restock and every delete say what will happen first and ask for confirmation, in one shared pattern.
4. Small fixes: per-page search with the right hint; one price format; the Products badge explains itself; empty
   categories are marked; (brand initials already exist — nothing to do).
5. The product list shows image, name, price, stock, status; low and out-of-stock are easy to tell apart.
6. The sidebar's My password and Log out have visible labels; sections are grouped and the current one is clear.

## Non-goals / anti-goals
- No redesign, no new colours, no new libraries. Dark mode must keep working (`admin-dark.css`).
- No change to what any admin action does on the server, except the shop menu filter in Batch 2.
- It must not become busier: fewer visible buttons per row than today, not more.
- Never touch admin accounts, passwords or sign-in.

## Approaches considered (and the pick)
- **Tables:** (a) keep seven columns and only scroll sideways: leaves the cramped feel. (b) cards everywhere:
  loses scanning on desktop. **(c) PICK: fewer columns on wide screens (brand and category become a small second
  line under the product name), a More menu for rare actions, cards below 640 px.**
- **Confirmations:** (a) a different prompt per action: inconsistent. (b) browser `confirm()`: cannot list products and
  blocks the page. **(c) PICK: one shared dialog (`confirmAction`) reused by all five risky actions**; it replaces the
  product delete pop-up and the in-row admin "Yes, delete" so there is a single pattern.
- **Header action:** (a) always "Add Product": today's bug. (b) open a pop-up per page: big change. **(c) PICK: the
  button names the page's action; for Brands, Categories and Admins it jumps to and focuses the add form that already
  sits at the top of that page.**

## Decisions (as decided; the builder does not reopen them)
**Header action by page.** Dashboard and Products: "Add product" (opens the Add Product page). Add Product page:
no button. Brands: "Add brand". Categories: "Add category". Admins (owners only, as today): "Add admin". Orders:
"Refresh" (reloads the orders). Messages and Sales Report: none (the report already has Download CSV and Print).
Search: shown only on Products and Orders, **one box per page with its own text**: Products "Search products, brands,
categories…", Orders "Search orders, customers, items…"; switching pages never carries text across.

**Tables.** Products columns: Product (photo, name, then "Brand · Category" in small text with the existing "Brand
off"/"Category off" tags), Price, Stock, Status, Actions. Stock keeps the − / + buttons, made at least 36 px, and the
bar. Visible actions: **Edit** and **Restock**; **Delete** goes in More. Admins: **Reset password** visible, **Delete**
in More. Brands (my addition, its row has up to four buttons): **Rename** visible; Add/Change logo, Remove logo and
Delete in More. Every action target is at least 36 × 36 px. Below 640 px Products, Admins and Brands rows stack as
cards (name, key facts, actions). The More menu must not be clipped by the table's scroll area: one floating menu
attached to the page, positioned from the button, closed by Escape, outside click and scrolling, reachable by keyboard
(`aria-haspopup`, `role="menu"`).

**Stock states.** Existing rule stays (0 = out, 1–10 = low, above = in). Status badge text stays ("Out of stock",
"Low stock", "In stock"); the quantity is also coloured (red for 0, amber for low) so state never relies on the bar
alone. Missing photos keep using the existing neutral placeholder.

**Confirmations.** `confirmAction({title, message, items, confirmLabel, danger})` shows a dialog; Cancel is focused
first for dangerous actions; Escape cancels. Texts:
- Bulk Restock: "Restock N out-of-stock products?" "Each one will be set to 20 units. This includes every brand,
  whatever brand is chosen." plus a list "Name 0 → 20" (first 8, then "and N more"). Button "Restock N products".
  With none out of stock: a message, no dialog.
- Delete product, delete admin: name the thing, say it cannot be undone (admin: "They will no longer be able to sign in").
- Delete brand or category: if it still has products, the dialog says "X still has N products. Move or delete them
  first." with only a Close button (the server already refuses); otherwise the usual delete text.

**Prices.** One `formatMoney(value)` for every price and total in the admin: `$` + thousands separators; cents shown
only when the amount has cents, then always two digits ($79,906, $1,299.50). Orders totals move to it too.

**Badge.** On the Products nav item the pill reads "N to restock" with a tooltip and screen-reader text "A low stock,
B out of stock" (N = A + B). It is hidden at 0.

**Empty categories.** In the admin Categories table a category with 0 products shows a tag "No products yet" (and, when
it is ON, "Hidden from shop until it has a product"). In the shop, the Shop menu, the phone menu and the category tabs
list only categories that are ON and have at least one visible product (the same rule `ShopCategories::descriptions()`
already uses: a product of an ON brand). A category page opened by its direct address still works.

**Sidebar.** Groups with small headings: Overview (Dashboard), Catalog (Products, Add product, Brands, Categories),
Sales (Orders, Sales report), Inbox (Messages), Team (Admins, owners only). "Message" becomes "Messages", "View"
becomes "View shop". The current section gets a purple left bar as well as the dark fill. At the bottom, **My password**
and **Log out** become text buttons with their icons.

## Batches
- **Batch 1:** header actions, the three tables (including the product list columns, so that row is rebuilt once),
  the shared confirmation dialog and its five uses.
- **Batch 2:** per-page search and hints, `formatMoney`, the badge, empty categories (admin tag + shop filter),
  sidebar groups and labels.
Each batch ships tested and checked in screenshots before the next starts.

## Constraints
- Admin pages are drawn by plain JS from JSON (`public/assets/js/admin.js`, `admins.js`, `categories.js`); the page is
  `resources/views/admin-view.blade.php`. Follow the existing helpers (`escapeHtml`, `escapeAttr`, `apiFetch`, `toast`);
  every database value stays escaped.
- Tests run on SQLite in memory (`php vendor/bin/phpunit` in `backend/`). The builder checks whether `tests/js/support.mjs`
  and Node are usable for the pure helpers; otherwise PHPUnit asserts on the served page and script text, and headless
  Chrome screenshots (desktop, 1000 px, 390 px, dark mode) are the check for layout.
- Some files are CRLF (`footer.blade.php`); check with `file` before editing, keep each file's endings.
- Hiding empty categories changes what the menu shows: shop tests that build a category with no product and expect it
  in the menu or tabs (look in `ShopCategoriesTest` and `ShopNavigationTest`) must create a product first. The new rule
  gets its own tests: empty ON category absent from menu, phone menu and tabs; present once it has a product of an ON
  brand; absent again if that brand is switched off; direct address still opens.

## Left to the builder
Exact class names and spacing, the dialog markup, how the floating menu is positioned, the card layout details, and
the wording of small tooltips, within the decisions above.

## My calls the owner can overrule
Dashboard keeps "Add product"; Orders gets "Refresh"; Brands gets the More treatment too; the badge wording "N to
restock"; money shows cents only when present; the old product pop-up and in-row admin confirm are replaced by the
shared dialog; direct category addresses keep working when a category is empty.
