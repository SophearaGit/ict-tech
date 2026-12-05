# Admin UI polish, Batch 1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Page-specific header actions, leaner tables with a More menu and phone cards, and one shared confirmation dialog for Bulk Restock and every delete.

**Architecture:** The admin screens are drawn by plain JS from JSON (`public/assets/js/admin.js`, `admins.js`, `categories.js`) into `resources/views/admin-view.blade.php`. New pure helpers (dialog HTML, More-menu HTML, header-action lookup) are tested in Node through the project's `vm` harness (`tests/js/support.mjs`), run by PHPUnit; page markup is tested with PHPUnit like `AdminViewTest`.

**Tech Stack:** Laravel (PHP 8.5), Blade, plain browser JS, Node 24 (`node --version` = v24.18.0) for `tests/js/*.test.mjs`, PHPUnit on SQLite in memory.

**Spec:** `docs/superpowers/specs/2026-12-05-admin-ui-polish-design.md` (approved by the owner 2026-12-05). This plan is Batch 1 only; Batch 2 (search, `formatMoney`, badge, empty categories, sidebar) is a separate plan.

## Global Constraints

- Work in `C:\Users\Dell\ict-tech\backend\`; run `php vendor/bin/phpunit` there and `node tests/js/<file>.test.mjs` for one script check. Check line endings with `file` before editing; keep each file's endings.
- No commits and no pushes until the owner asks. Never touch admin accounts, passwords or sign-in.
- Look: keep the light background and purple accent; no new colours, libraries or fonts; dark mode classes (`dark:`) must be kept on everything new.
- Every action target is at least 36 x 36 px (`w-9 h-9`). Below 640 px the Products, Admins and Brands rows become stacked cards.
- Every value from the database goes through `escapeHtml` / `escapeAttr`.
- Bulk Restock sets each out-of-stock product (every brand, whatever brand filter is chosen) to **20**; its dialog lists the first **8** products as `Name 0 → 20`, then `and N more`.
- Header action by page: dashboard, products → `Add product`; add, messages, report → none; brands → `Add brand`; categories → `Add category`; admins → `Add admin`; history (Orders) → `Refresh`.
- Dialog copy: Bulk Restock title `Restock N out-of-stock products?` (`Restock 1 out-of-stock product?` for one), button `Restock N products`; delete texts name the thing and say it cannot be undone (admin: `They will no longer be able to sign in.`); a brand or category with products says `<Name> still has N products. Move or delete them first.` with only a Close button.

## Review Focus

- A product, brand, category or admin name containing markup stays inert text in the dialog, the More menu label and the card labels (Tasks 1, 3, 4).
- Double-clicking Confirm runs the action once (Task 1).
- If one request of a Bulk Restock fails, the table is still refreshed and the toast says some failed (Task 2).
- Deleting a brand or category that has products never sends a DELETE (Task 2).
- The More menu closes on Escape and on an outside click, and focus returns to its button (Task 3).

---

### Task 1: The shared confirmation dialog, and the script-check runner

**Files:**
- Create: `tests/Feature/StorefrontScriptsTest.php` (the runner `tests/js/support.mjs` already refers to but git never had)
- Create: `tests/js/admin-confirm.test.mjs`
- Modify: `public/assets/js/admin.js` (new functions below; the old product delete modal goes in Task 2)
- Modify: `resources/views/admin-view.blade.php` (add `#confirm-modal` beside the old `#delete-modal`, same backdrop/card classes)
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Produces: `confirmDialogHtml(options): string` (pure); `confirmAction(options): Promise<boolean>`; `answerConfirm(accepted: boolean): void`. `options` = `{ title: string, message: string, items?: Array<{label: string, detail?: string}>, confirmLabel?: string | null, danger?: boolean }`. `confirmLabel: null` means information only (a Close button, resolves `false`). Modal markup: `#confirm-modal` (`role="dialog" aria-modal="true" aria-labelledby="confirm-title"`) containing `#confirm-body`; Confirm and Cancel buttons call `answerConfirm(true|false)`.

- [ ] **Step 1: Write the failing tests.**
  - `StorefrontScriptsTest::test_every_script_check_passes`: runs `node` on each `tests/js/*.test.mjs` (Symfony `Process`), asserts exit code 0 with the script's output as the failure message; `markTestSkipped('Node is not installed')` when `node --version` fails.
  - `admin-confirm.test.mjs` (uses `makeContext`, `makePage`, `load`, `suite`, `HOSTILE`, `tags`, `problems`): `confirmDialogHtml` with each `HOSTILE` string as title, message and item label yields no `script`/`img` tags and `problems(html)` empty; 12 items give 8 `<li>` and the text `and 4 more`; `danger: true` gives a confirm button with `bg-red-500`; `confirmLabel: null` gives no confirm button; `confirmAction` resolves `true` after `answerConfirm(true)` and `false` after `answerConfirm(false)`; a second `answerConfirm(true)` after the first does nothing (no second resolve) and the modal is hidden afterwards.
  - `AdminViewTest::test_admin_view_has_the_shared_confirmation_dialog`: page contains `id="confirm-modal"`, `id="confirm-body"`, `aria-modal="true"`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_admin_view_has_the_shared_confirmation_dialog'`. Expected: both FAIL (the script check on a missing function, the view test on a missing id).
- [ ] **Step 3: Implement** the three functions in `admin.js` and the modal in the blade file. Escape with `escapeHtml`; Escape key and a click on the backdrop call `answerConfirm(false)`; focus Cancel (or Close) first when `danger` is true, otherwise Confirm; return focus to the element that was focused before opening; `answerConfirm` disables the buttons and hides the modal before resolving.
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 2: Bulk Restock and the four deletes use the dialog

**Files:**
- Modify: `public/assets/js/admin.js` (`showBulkRestock`, replace `openDelete`/`closeDeleteModal`/`confirmDelete`/`deleteId` with `deleteProduct`, `deleteBrand`; row button at the old `openDelete` call site now calls `deleteProduct`)
- Modify: `public/assets/js/categories.js` (`deleteCategory`)
- Modify: `public/assets/js/admins.js` (`deleteAdmin` asks first; remove `startDeleteAdmin`, `cancelDeleteAdmin`, `deletingAdminId` and the in-row "Yes, delete" markup; the row's Delete button calls `deleteAdmin(id)` for now)
- Modify: `resources/views/admin-view.blade.php` (remove `#delete-modal`; the Bulk Restock button's tooltip stays)
- Create: `tests/js/admin-confirm-actions.test.mjs`
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Consumes: `confirmAction(options): Promise<boolean>` from Task 1.
- Produces: `showBulkRestock(): Promise<void>`, `deleteProduct(id: string): Promise<void>`, `deleteBrand(id: number): Promise<void>`, `deleteCategory(id: number): Promise<void>`, `deleteAdmin(id: number): Promise<void>`: each asks first and sends nothing on Cancel.

- [ ] **Step 1: Write the failing tests** in `admin-confirm-actions.test.mjs` with stubbed `confirmAction`, `apiFetch` (records calls), `toast`, `refreshAll`, `renderBrandsTable`, etc.:
  - Bulk Restock with no out-of-stock product: a toast, `confirmAction` not called, no request. With 3: `confirmAction` called once with title `Restock 3 out-of-stock products?` and 3 items `{label: name, detail: '0 → 20'}`; Cancel sends no request; Confirm sends three PUTs with `{"qty":20}`; with one PUT failing the toast is `Some items failed to restock.` and `refreshAll` was still called.
  - `deleteProduct`: Cancel sends nothing; Confirm sends `DELETE /admin/products/<id>` and removes it from `products`.
  - `deleteBrand` with `productCount` 2: `confirmAction` called with `confirmLabel: null` and message `X still has 2 products. Move or delete them first.`, no DELETE; with 0: Cancel sends nothing, Confirm sends `DELETE /admin/brands/<id>`. `deleteCategory` the same with `/admin/categories/<id>`.
  - `deleteAdmin`: message contains `They will no longer be able to sign in.`; Cancel sends nothing; Confirm sends the existing DELETE request for that admin.
  - `AdminViewTest::test_the_old_product_delete_pop_up_is_gone`: page lacks `id="delete-modal"` and `confirmDelete()`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_old_product_delete_pop_up_is_gone'`. Expected: FAIL (confirmations missing, old modal still present).
- [ ] **Step 3: Implement** the five functions with the dialog copy from Global Constraints; keep every existing success/failure toast and state update; after a partial Bulk Restock failure call `refreshAll()` and show the failure toast.
- [ ] **Step 4: Run the same command, then `php vendor/bin/phpunit --filter Admin`.** Expected: PASS, no other admin test broken.

### Task 3: The More menu and the leaner Products table

**Files:**
- Modify: `public/assets/js/admin.js` (`renderProductsTable`, new menu functions)
- Modify: `resources/views/admin-view.blade.php` (Products `<thead>`: Product, Price, Stock, Status, Actions; table gets class `rtable`; card CSS in the existing `<style>` block under `@media (max-width: 639px)`)
- Create: `tests/js/admin-tables.test.mjs`
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Consumes: `deleteProduct(id: string)` from Task 2.
- Produces: `moreMenuHtml(menuId: string, label: string, items: Array<{label: string, onclick: string, danger?: boolean}>): string` (registers `moreMenus[menuId] = items` and returns the trigger button: `aria-haspopup="menu"`, `aria-label="More actions for <label>"`, `onclick="openMoreMenu(this, '<menuId>')"`, classes include `w-9 h-9`); `moreMenuItemsHtml(items): string` (pure, `role="menuitem"` buttons); `openMoreMenu(button: HTMLElement, menuId: string): void` (one floating `#more-menu` on `document.body`, placed from the button's rectangle so the table's scroll area cannot clip it); `closeMoreMenu(): void` (Escape, outside click, scroll, resize; focus back to the button). Row cells carry `data-label` for the card layout.

- [ ] **Step 1: Write the failing tests** in `admin-tables.test.mjs` (load every function `renderProductsTable` calls; stub `safeImageUrl` and `productPlaceholderHTML` if they live in another script):
  - A product row shows `openEdit('<id>')` and `openRestock('<id>')` buttons and a More button, and does not contain `deleteProduct(` outside the registered menu; `moreMenus['product-<id>']` has one item `Delete` with `onclick` `deleteProduct('<id>')` and `danger: true`.
  - The sub-line reads `Brand · Category` (existing `Brand off` / `Category off` tags kept); with each `HOSTILE` string as brand, category or product name `problems(html)` is empty.
  - Quantity text carries `text-red-600` for 0, `text-amber-700` for 1-10, neither above 10; the status badge text is unchanged (`Out of Stock`, `Low Stock`, `In Stock`); the − and + buttons and the icon buttons carry `w-9 h-9`.
  - `moreMenuItemsHtml` escapes labels; `openMoreMenu` creates an element with `role="menu"` holding the items, `closeMoreMenu` removes it, and an Escape key event closes it (extend `support.mjs` only where its stand-in page lacks something).
  - `AdminViewTest::test_the_products_table_has_five_focused_columns`: within `id="view-products"` the headings appear in order Product, Price, Stock, Status, Actions, and `>Brand<` and `>Category<` are not table headings there; the table class contains `rtable`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_products_table_has_five_focused_columns'`. Expected: FAIL.
- [ ] **Step 3: Implement** per the Interfaces; card CSS: below 640 px `.rtable thead` hidden, each `tr` a bordered rounded block, each `td` a flex row showing its `data-label`, actions row last.
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 4: Admins and Brands tables

**Files:**
- Modify: `public/assets/js/admins.js` (`renderAdminsTable`), `public/assets/js/admin.js` (`renderBrandsTable`)
- Modify: `resources/views/admin-view.blade.php` (admins and brands tables get class `rtable`)
- Test: `tests/js/admin-tables.test.mjs`, `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Consumes: `moreMenuHtml(menuId, label, items)` from Task 3; `deleteAdmin(id)`, `deleteBrand(id)` from Task 2.
- Produces: staff row: `Reset password` visible, menu `admin-<id>` with `Delete` (`deleteAdmin(<id>)`, danger); owner row unchanged (no actions); brand row: `Rename` visible, menu `brand-<id>` with `Add logo` or `Change logo` (`pickBrandLogo(<id>)`), `Remove logo` (`removeBrandLogo(<id>)`, only when a logo exists) and `Delete` (`deleteBrand(<id>)`, danger). Rename and Reset-password edit modes are unchanged.

- [ ] **Step 1: Write the failing tests** (append to `admin-tables.test.mjs`): the admin and brand rows have exactly the visible buttons above and the menus above; `Remove logo` is absent for a brand with no logo; the owner row has no menu; `HOSTILE` names stay inert in the rows and in `aria-label`s. `AdminViewTest::test_the_admins_and_brands_tables_can_turn_into_cards`: page contains two more `rtable` tables (brands, and admins for an owner).
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_admins_and_brands_tables_can_turn_into_cards'`. Expected: FAIL.
- [ ] **Step 3: Implement** both renderers with `data-label` on every cell.
- [ ] **Step 4: Run the same command.** Expected: PASS.

### Task 5: The header action matches the page, then the whole check

**Files:**
- Modify: `resources/views/admin-view.blade.php` (the top-bar button becomes `#header-action` with `#header-action-label`, `onclick="runHeaderAction()"`)
- Modify: `public/assets/js/admin.js` (`showView` calls `updateHeaderAction(view)` after its element guard)
- Create: `tests/js/admin-header.test.mjs`
- Test: `tests/Feature/AdminViewTest.php`

**Interfaces:**
- Produces: `headerActionFor(view: string): { label: string } | null` (pure, per the table in Global Constraints); `updateHeaderAction(view: string): void` (sets label text and `aria-label`, toggles `hidden`); `runHeaderAction(): void` (dashboard/products → `showView('add')`; brands → focus `#brand-add-name`; categories → `#category-add-name`; admins → `#admin-add-name`, each also `scrollIntoView`; history → `loadOrders()`).

- [ ] **Step 1: Write the failing tests:** `headerActionFor` for all nine views (`dashboard`, `products`, `add`, `history`, `messages`, `brands`, `categories`, `admins`, `report`) gives the labels in Global Constraints; `updateHeaderAction('report')` hides the button and `('brands')` shows it labelled `Add brand`; `runHeaderAction` with `currentView` `brands` focuses the brand input and with `history` calls `loadOrders`; the source of `showView` contains `updateHeaderAction(view)`. `AdminViewTest::test_the_top_bar_button_is_page_specific`: page has `id="header-action"` and `onclick="runHeaderAction()"`, and the top bar no longer contains the fixed text `Add Product`.
- [ ] **Step 2: Run:** `php vendor/bin/phpunit --filter 'StorefrontScriptsTest|test_the_top_bar_button_is_page_specific'`. Expected: FAIL.
- [ ] **Step 3: Implement** the three functions and the markup; the label stays `hidden sm:inline` like today.
- [ ] **Step 4: Run the same command, then the whole suite:** `php vendor/bin/phpunit` and `php vendor/bin/pint --test tests/Feature/StorefrontScriptsTest.php tests/Feature/AdminViewTest.php`. Expected: all green.
- [ ] **Step 5: Look at it.** Headless sign-in is not possible, so build a scratch page (not committed): fetch the rendered `/admin/view` as an owner from a temporary server on port 8011 (a local owner session only; never touch the live site or its credentials), save it with absolute asset URLs and a small script that makes `fetch` answer `/admin/products`, `/admin/brands`, `/admin/admins` and `/admin/orders` from fixtures, then screenshot Products, Brands and Admins with headless Chrome at 1280, 1000 and 390 px, light and dark; confirm no clipped menu, readable low/out states, labelled header buttons per page. Say plainly what could not be checked (real clicks), stop the server, leave everything uncommitted.
