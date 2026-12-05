/* ── API helper (CSRF-aware fetch against the real products backend) ── */
function apiFetch(url, options = {}) {
  const token = document.querySelector('meta[name="csrf-token"]')?.content;
  return fetch(url, {
    ...options,
    headers: {
      'Accept': 'application/json',
      'X-CSRF-TOKEN': token,
      // A FormData body (a logo upload) must NOT get a JSON Content-Type: the browser has to add its own multipart boundary.
      ...(options.body && !(options.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
      ...(options.headers || {}),
    },
  }).then(async res => {
    // A logged-out admin never gets data: the server sends the login page (the browser follows the
    // redirect to it) or 401 / 419 "page expired". Say so plainly instead of failing to read HTML as JSON.
    if (res.status === 401 || res.status === 419 || (res.redirected && new URL(res.url).pathname === '/admin/login')) {
      const expired = new Error('Your session has expired. Please log in again.');
      expired.sessionExpired = true;
      throw expired;
    }
    // nginx answers a body over its limit with an HTML 413 page, never JSON; say what happened in plain words.
    if (res.status === 413) throw new Error('That file is too big. Pictures and logos must be under 800 KB.');
    if (!res.ok) {
      const err = await res.json().catch(() => ({}));
      throw new Error(err.error || err.message || `Request failed (${res.status})`);
    }
    if (res.status === 204) return null;
    return res.json().catch(() => {
      throw new Error('The server sent an unexpected reply. Please refresh the page and try again.');
    });
  });
}

/* ── State ── */
let products = [];
let currentView = 'dashboard';
let tableFilter = 'all';
let productsQ = '';  // what was typed in the search box on the Products page
let ordersQ = '';    // what was typed in the search box on the Orders page (each page keeps its own text)
let brandFilter = null; // the brand id chosen in the Brand drop-down of the Products page (null = all brands)
let editingId = null;
let restockId = null;
let brands = [];             // [{id, name, productCount}] from /admin/brands, kept sorted by name
let renamingBrandId = null;  // the Brands-table row that is currently in rename mode

/* ── Money ──
   The one way the admin writes a price or a total: "$" + thousands separators, cents only when there are some
   ($79,906, $1,299.50, $0). A price from the server may be a number or a string such as "79906.00"; anything that is
   not a number reads $0. Used by the product and order tables and (through formatAnalyticsMoney) the dashboard and
   the sales report. */
function formatMoney(value) {
  const number = Number(value);
  if (!Number.isFinite(number)) return '$0';
  const cents = Math.round(Math.abs(number) * 100); // whole cents, so 0.1 + 0.2 reads $0.30
  const rest = cents % 100;
  const sign = number < 0 && cents > 0 ? '-' : '';
  return `${sign}$${Math.floor(cents / 100).toLocaleString('en-US')}${rest ? `.${String(rest).padStart(2, '0')}` : ''}`;
}

/* ── Status helpers ── */
function statusOf(p) {
  if (p.qty === 0) return 'out';
  if (p.qty <= 10) return 'low';
  return 'in';
}
function statusBadge(p) {
  const s = statusOf(p);
  if (s === 'out') return `<span class="badge-out text-[10px] font-semibold px-2 py-0.5 rounded-full">Out of Stock</span>`;
  if (s === 'low') return `<span class="badge-low text-[10px] font-semibold px-2 py-0.5 rounded-full">Low Stock</span>`;
  return `<span class="badge-in text-[10px] font-semibold px-2 py-0.5 rounded-full">In Stock</span>`;
}

// A thin bar under the quantity: how full the stock is compared with the biggest stock (green, amber or red like the badge).
// It is only a picture; the number and the status badge say the same in words, so screen readers skip it.
function stockBarHtml(p, maxQty) {
  const pct = Math.round((p.qty / maxQty) * 100);
  const color = statusOf(p) === 'out' ? 'bg-red-400' : statusOf(p) === 'low' ? 'bg-amber-400' : 'bg-green-400';
  return `<div class="stock-bar mt-1.5 w-full max-w-[7rem] bg-gray-100 dark:bg-neutral-600 rounded-full h-1.5 overflow-hidden" aria-hidden="true">
          <div class="${color} h-1.5 rounded-full transition-all duration-500" style="width:${pct}%"></div>
        </div>`;
}

// The brand name (escaped), plus a small tag when the product's brand is switched OFF (hidden from the shop).
function brandCellHtml(p) {
  const tag = p.brandActive === false
    ? ' <span class="ml-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-neutral-600 dark:text-white whitespace-nowrap">Brand off</span>'
    : '';
  return escapeHtml(p.brand) + tag;
}

// The category's name (escaped; the raw code for an old product whose code is not in the list), plus a small
// tag when the product's category is switched OFF (hidden from the shop).
function categoryCellHtml(p) {
  const tag = p.categoryActive === false
    ? ' <span class="ml-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-neutral-600 dark:text-white whitespace-nowrap">Category off</span>'
    : '';
  return escapeHtml(p.categoryName || p.category) + tag;
}

/* ── Init ── */
function init() {
  apiFetch('/admin/products')
    .then(data => {
      products = data;
      refreshAll();
    })
    .catch(() => toast('Failed to load products.'));
  loadBrands();
}

function refreshAll() {
  updateStats();
  renderRecentTable();
  renderAlertsPanel();
  renderProductsTable();
  updateLowBadge();
  if (currentView === 'brands') renderBrandsTable();
}

/* ── Stats ── */
function updateStats() {
  const total = products.length;
  const inS   = products.filter(p => statusOf(p) === 'in').length;
  const low   = products.filter(p => statusOf(p) === 'low').length;
  const out   = products.filter(p => statusOf(p) === 'out').length;
  document.getElementById('stat-total').textContent   = total;
  document.getElementById('stat-instock').textContent = inS;
  document.getElementById('stat-low').textContent     = low;
  document.getElementById('stat-out').textContent     = out;
}

// What the count on the Products menu item counts: the products that are low (1 to 10) plus those that are out (0).
function lowBadgeInfo(list) {
  const low = list.filter(p => statusOf(p) === 'low').length;
  const out = list.filter(p => statusOf(p) === 'out').length;
  const count = low + out;
  return { count, low, out, text: `${count} to restock`, detail: `${low} low stock, ${out} out of stock` };
}

function updateLowBadge() {
  const info = lowBadgeInfo(products);
  const badge = document.getElementById('low-stock-badge');
  // Built from numbers only. The split goes in the tooltip and, hidden from the eye, in the text a screen reader reads.
  badge.innerHTML = `${info.text}<span class="sr-only"> (${info.detail})</span>`;
  badge.setAttribute('title', info.detail);
  badge.classList.toggle('hidden', info.count === 0);
}

/* ── Dashboard recent table ── */
function renderRecentTable() {
  const tbody = document.getElementById('recent-tbody');
  const recent = [...products].slice(-6).reverse();
  tbody.innerHTML = recent.map(p => `
    <tr class="trow border-b border-gray-50 dark:border-neutral-600 last:border-0">
      <td class="px-5 py-3 flex items-center gap-3">
        <span class="text-sm font-medium text-gray-800 dark:text-white truncate max-w-[200px]">${p.name}</span>
      </td>
      <td class="px-3 py-3 text-sm font-semibold text-gray-900 dark:text-white">${formatMoney(p.price)}</td>
      <td class="px-3 py-3 text-sm text-gray-600 dark:text-white">${p.qty}</td>
      <td class="px-3 py-3">${statusBadge(p)}</td>
    </tr>`).join('');
}

/* ── Alerts panel ── */
function renderAlertsPanel() {
  const panel = document.getElementById('alerts-panel');
  const alerts = products.filter(p => statusOf(p) !== 'in');
  if (alerts.length === 0) {
    panel.innerHTML = `<div class="text-center py-8 text-gray-400 text-sm">✅ All products are well stocked!</div>`;
    return;
  }
  panel.innerHTML = alerts.map(p => `
    <div class="flex items-center justify-between gap-2 bg-gray-50 rounded-xl px-3 py-2.5">
      <div class="flex items-center gap-2 min-w-0">
        <span class="text-base">${p.emoji || "📦"}</span>
        <div class="min-w-0">
          <p class="text-xs font-semibold text-gray-800 truncate">${p.name}</p>
          <p class="text-[10px] text-gray-400">${p.qty} left</p>
        </div>
      </div>
      <button onclick="openRestock('${p.id}')"
        class="flex-shrink-0 text-[10px] font-semibold bg-indigo-100 text-indigo-600 hover:bg-indigo-200 px-2.5 py-1 rounded-lg transition-colors">
        Restock
      </button>
    </div>`).join('');
}

/* ── Products table ── */
// The Brand drop-down and the search box narrow the Products table.
// The brand is matched by id (a rename never breaks it); the search matches name, brand and category text.
function narrowByBrandAndSearch(list) {
  if (brandFilter !== null) list = list.filter(p => p.brandId === brandFilter);
  if (productsQ) {
    const q = productsQ.toLowerCase();
    list = list.filter(p => p.name.toLowerCase().includes(q) || p.brand.toLowerCase().includes(q)
      || p.category.toLowerCase().includes(q) || (p.categoryName || '').toLowerCase().includes(q));
  }
  return list;
}

// Says why a table is empty: a brand with no products at all reads differently from "nothing matches your filter".
function setEmptyProductsText() {
  const brandHasNone = brandFilter !== null && !products.some(p => p.brandId === brandFilter);
  document.getElementById('products-empty-title').textContent = brandHasNone ? 'No products for this brand' : 'No products found';
  document.getElementById('products-empty-hint').textContent = brandHasNone
    ? 'Add a product for this brand from Add Products.'
    : 'Try adjusting your filter or search.';
}

// Fills the Brand drop-down. Every brand is offered, a switched-off one labelled "(off)", because the admin
// must be able to see the products of any brand. Called whenever the brand list changes.
function renderBrandFilters() {
  let reset = false;
  if (brandFilter !== null && !brands.some(b => b.id === brandFilter)) { brandFilter = null; reset = true; } // that brand was deleted
  const select = document.getElementById('products-brand-filter');
  if (select) {
    select.innerHTML = '<option value="">All brands</option>'
      + brands.map(b => `<option value="${b.id}">${escapeHtml(b.name)}${b.isActive ? '' : ' (off)'}</option>`).join('');
    select.value = brandFilter === null ? '' : String(brandFilter);
  }
  if (reset) renderProductsTable();
}

function setBrandFilter(value) {
  brandFilter = value === '' ? null : Number(value);
  renderBrandFilters();
  renderProductsTable();
}

function renderProductsTable() {
  let list = [...products];
  if (tableFilter !== 'all') list = list.filter(p => statusOf(p) === tableFilter);
  list = narrowByBrandAndSearch(list);

  const empty = document.getElementById('products-empty');
  const tbody = document.getElementById('products-tbody');

  if (list.length === 0) {
    tbody.innerHTML = '';
    setEmptyProductsText();
    empty.classList.remove('hidden');
    return;
  }
  empty.classList.add('hidden');

  // The stock bar is measured against the biggest stock of ALL products, so bars stay comparable while a brand is chosen.
  const maxQty = Math.max(...products.map(p => p.qty), 50);

  // Five cells: product (with its brand and category underneath), price, stock, status, actions. Edit and Restock stay
  // in view; Delete is under "More". Every button is at least 36 px (w-9 h-9). On a phone the row turns into a card
  // (the data-label of each cell is its caption, see .rtable in the page's style block).
  const iconBtn = 'w-9 h-9 inline-flex items-center justify-center rounded-lg transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
  const stepBtn = 'w-9 h-9 rounded-lg bg-gray-100 dark:bg-neutral-600 dark:text-white text-gray-600 flex items-center justify-center text-base font-bold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
  tbody.innerHTML = list.map(p => {
    const state = statusOf(p);
    const qtyClass = state === 'out' ? 'text-red-600 dark:text-red-300 font-semibold'
      : state === 'low' ? 'text-amber-700 dark:text-amber-300 font-semibold'
      : 'text-gray-700 dark:text-white font-medium';
    const name = escapeAttr(p.name);
    return `
    <tr class="trow rcard border-b border-gray-50 dark:border-neutral-600 last:border-0">
      <td class="px-5 py-3.5" data-label="">
        <div class="flex items-center gap-3 min-w-0">
          ${productThumbHtml(p)}
          <div class="min-w-0">
            <p class="text-sm font-medium text-gray-900 dark:text-white">${escapeHtml(p.name)}</p>
            <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">${brandCellHtml(p)} · ${categoryCellHtml(p)}</p>
            ${p.trending ? `<span class="text-[10px] text-indigo-500 font-semibold">🔥 Trending</span>` : ''}
          </div>
        </div>
      </td>
      <td class="px-3 py-3.5 text-sm font-semibold text-gray-900 dark:text-white" data-label="Price">${formatMoney(p.price)}</td>
      <td class="px-3 py-3.5" data-label="Stock">
        <div>
          <div class="flex items-center gap-2">
            <span class="text-sm ${qtyClass} w-8 text-right">${p.qty}</span>
            <div class="flex gap-1">
              <button onclick="quickQty('${p.id}',-1)" title="Remove 1" aria-label="Remove 1 from ${name}"
                class="${stepBtn} hover:bg-red-100 hover:text-red-600">−</button>
              <button onclick="quickQty('${p.id}',1)" title="Add 1" aria-label="Add 1 to ${name}"
                class="${stepBtn} hover:bg-green-100 hover:text-green-600">+</button>
            </div>
          </div>
          ${stockBarHtml(p, maxQty)}
        </div>
      </td>
      <td class="px-3 py-3.5" data-label="Status">${statusBadge(p)}</td>
      <td class="px-3 py-3.5" data-label="Actions">
        <div class="flex items-center gap-1">
          <button onclick="openEdit('${p.id}')" title="Edit" aria-label="Edit ${name}"
            class="${iconBtn} hover:bg-indigo-50 hover:text-indigo-600 text-gray-500 dark:text-gray-300">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
          </button>
          <button onclick="openRestock('${p.id}')" title="Restock" aria-label="Restock ${name}"
            class="${iconBtn} hover:bg-green-50 hover:text-green-600 text-gray-500 dark:text-gray-300">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
          </button>
          ${moreMenuHtml(`product-${p.id}`, p.name, [{ label: 'Delete', onclick: `deleteProduct('${p.id}')`, danger: true }])}
        </div>
      </td>
    </tr>`;
  }).join('');
}

/* ── "More" menu: the rarely used actions of a table row ──
   moreMenuHtml() draws the row's "⋯" button and remembers its items; openMoreMenu() shows ONE floating menu on the page
   (not inside the table, whose scroll area would clip it), placed under the button. It closes on Escape (focus goes back
   to the button), on a click elsewhere, on scrolling and on resizing. The items are code written in this file (their
   onclick text never comes from the database); only the labels are escaped. */
const moreMenus = {};     // menu id -> [{ label, onclick, danger }], filled while the rows are drawn
let moreMenuEl = null;    // the open floating menu, or null
let moreMenuButton = null; // the button that opened it

function moreMenuHtml(menuId, label, items) {
  moreMenus[menuId] = items;
  return `<button type="button" aria-haspopup="menu" aria-expanded="false" aria-label="More actions for ${escapeAttr(label)}" title="More"
      onclick="openMoreMenu(this, '${escapeAttr(menuId)}')"
      class="more-btn w-9 h-9 inline-flex items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-neutral-600 dark:hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 transition-colors">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 12h.01M12 12h.01M19 12h.01"/></svg>
    </button>`;
}

function moreMenuItemsHtml(items) {
  return items.map(item => `<button type="button" role="menuitem" onclick="closeMoreMenu(); ${escapeAttr(item.onclick)}"
      class="w-full text-left px-3 py-2.5 rounded-lg text-sm font-medium ${item.danger ? 'text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-neutral-600'} focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">${escapeHtml(item.label)}</button>`).join('');
}

function openMoreMenu(button, menuId) {
  const sameButton = moreMenuButton === button;
  closeMoreMenu(false);
  if (sameButton) return; // a second click on the same button just closes the menu
  const items = moreMenus[menuId];
  if (!items || items.length === 0) return;

  const menu = document.createElement('div');
  menu.id = 'more-menu';
  menu.setAttribute('role', 'menu');
  menu.className = 'bg-white dark:bg-neutral-700 border border-gray-100 dark:border-neutral-600 rounded-xl shadow-lg p-1';
  // The page's CSS comes from the Tailwind CDN, which writes the rules for a NEW element a moment after it is added,
  // and the size is measured right below. So what the placing depends on (fixed, minimum width, layer) is set inline.
  menu.style.position = 'fixed';
  menu.style.minWidth = '10rem';
  menu.style.zIndex = '60';
  menu.innerHTML = moreMenuItemsHtml(items);
  document.body.appendChild(menu);

  // Under the button with the right edges lined up; above it when there is no room below; always inside the screen.
  const rect = button.getBoundingClientRect();
  const width = menu.offsetWidth || 160;
  const height = menu.offsetHeight || items.length * 44 + 8;
  const left = Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8));
  const fitsBelow = rect.bottom + 4 + height <= window.innerHeight - 8;
  menu.style.left = `${left}px`;
  menu.style.top = `${fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - height - 4)}px`;

  moreMenuEl = menu;
  moreMenuButton = button;
  button.setAttribute('aria-expanded', 'true');
  menu.querySelector('[role="menuitem"]')?.focus({ preventScroll: true });
}

function closeMoreMenu(returnFocus = true) {
  if (moreMenuEl) { moreMenuEl.remove(); moreMenuEl = null; }
  if (moreMenuButton) {
    const button = moreMenuButton;
    moreMenuButton = null;
    button.setAttribute('aria-expanded', 'false');
    if (returnFocus && typeof button.focus === 'function') button.focus();
  }
}

function moreMenuKeydown(event) {
  if (!moreMenuEl) return;
  if (event.key === 'Escape') { event.preventDefault(); closeMoreMenu(); return; }
  if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
  // Arrow keys walk through the items, wrapping around.
  event.preventDefault();
  const items = [...moreMenuEl.querySelectorAll('[role="menuitem"]')];
  if (items.length === 0) return;
  const at = items.indexOf(document.activeElement);
  const next = event.key === 'ArrowDown' ? (at + 1) % items.length : (at <= 0 ? items.length - 1 : at - 1);
  items[next].focus();
}

function moreMenuOutsideClick(event) {
  if (!moreMenuEl) return;
  const target = event.target;
  // The menu itself and any More button handle their own clicks.
  if (target && typeof target.closest === 'function' && (target.closest('#more-menu') || target.closest('.more-btn'))) return;
  closeMoreMenu(false);
}

document.addEventListener('keydown', moreMenuKeydown);
document.addEventListener('click', moreMenuOutsideClick);
window.addEventListener('scroll', () => closeMoreMenu(false), true); // true: also scrolls inside the table's scroll area
window.addEventListener('resize', () => closeMoreMenu(false));

/* ── Contact messages ── */
let messages = [];
let messagesLoaded = false;

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str ?? '';
  return div.innerHTML;
}

// For values placed inside a double-quoted HTML attribute (escapeHtml leaves quotes alone).
function escapeAttr(str) {
  return escapeHtml(str).replace(/"/g, '&quot;');
}

function formatMessageDate(iso) {
  return new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
}

function renderMessagesList() {
  const list = document.getElementById('messages-list');
  const empty = document.getElementById('messages-empty');
  if (!list) return;

  if (messages.length === 0) {
    list.innerHTML = '';
    empty.classList.remove('hidden');
    return;
  }
  empty.classList.add('hidden');

  list.innerHTML = messages.map(m => `
    <div class="px-6 py-5">
      <div class="flex flex-wrap items-baseline justify-between gap-2 mb-1.5">
        <p class="font-semibold text-gray-900 dark:text-white">${escapeHtml(m.name)}
          <span class="font-normal text-gray-400 text-sm">&lt;${escapeHtml(m.email)}&gt;</span>
        </p>
        <span class="text-xs text-gray-400">${formatMessageDate(m.created_at)}</span>
      </div>
      ${m.subject ? `<p class="text-xs font-semibold text-indigo-500 uppercase tracking-wide mb-1.5">${escapeHtml(m.subject)}</p>` : ''}
      <p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line">${escapeHtml(m.message)}</p>
    </div>`).join('');
}

function loadMessages() {
  apiFetch('/admin/messages')
    .then(data => { messages = data; renderMessagesList(); })
    .catch(() => toast('Failed to load messages.'));
}

/* ── Brands (managed list: the Brands page, plus the brand selects in the product form and edit modal) ── */
function sortBrands() {
  brands.sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base', numeric: true }));
}

// Server messages can contain a brand name, and toast() writes HTML, so escape them.
function toastError(e, fallback) {
  toast(escapeHtml((e && e.message) || fallback || 'Something went wrong.'));
}

function loadBrands() {
  return apiFetch('/admin/brands')
    .then(data => { brands = data; renderBrandSelects(); renderBrandsTable(); })
    .catch(() => toast('Failed to load brands.'));
}

// Rebuild both brand selects from `brands`, keeping whatever is currently selected.
// Only the Add Product form's select ends with "+ Add new brand…".
function renderBrandSelects() {
  // A product can only join a brand that is ON. The edit window also keeps the product's own brand
  // when that brand is OFF (labelled "(off)"), because saving sends the brand back and must keep working.
  const onOptions = brands.filter(b => b.isActive).map(b => `<option value="${b.id}">${escapeHtml(b.name)}</option>`).join('');
  [['f-brand', true], ['m-brand', false]].forEach(([id, withNew]) => {
    const select = document.getElementById(id);
    if (!select) return;
    let options = onOptions;
    if (id === 'm-brand' && editingId !== null) {
      const own = products.find(x => x.id === editingId);
      const ownBrand = own && brands.find(b => b.id === own.brandId);
      if (ownBrand && !ownBrand.isActive) options += `<option value="${ownBrand.id}">${escapeHtml(ownBrand.name)} (off)</option>`;
    }
    const current = select.value;
    select.innerHTML = `<option value="">Select brand…</option>${options}`
      + (withNew ? '<option value="__new__">+ Add new brand…</option>' : '');
    if ([...select.options].some(o => o.value === current)) select.value = current;
  });
  renderBrandFilters(); // the Brand filter on the Products page follows the same brand list
}

function onBrandChange(select) {
  const adding = select.value === '__new__';
  document.getElementById('new-brand-box').classList.toggle('hidden', !adding);
  if (adding) document.getElementById('new-brand-name').focus();
}

function cancelNewBrand() {
  const select = document.getElementById('f-brand');
  if (select.value === '__new__') select.value = '';
  document.getElementById('new-brand-name').value = '';
  document.getElementById('new-brand-box').classList.add('hidden');
}

// Inline "+ Add new brand…" in the product form: create it, then select it.
function saveNewBrand() {
  const name = document.getElementById('new-brand-name').value.trim();
  if (!name) { toast('Type the new brand name first.'); return; }

  apiFetch('/admin/brands', { method: 'POST', body: JSON.stringify({ name }) })
    .then(created => {
      brands.push(created);
      sortBrands();
      renderBrandSelects();
      renderBrandsTable();
      document.getElementById('f-brand').value = String(created.id);
      cancelNewBrand();
      toast('Brand added!');
    })
    .catch(e => toastError(e, 'Failed to add brand.'));
}

function renderBrandsTable() {
  const tbody = document.getElementById('brands-tbody');
  const empty = document.getElementById('brands-empty');
  if (!tbody) return;

  empty.classList.toggle('hidden', brands.length > 0);
  // Every button is at least 36 px tall (min-h-[36px]); the logo actions and Delete sit under "More".
  const btn = 'px-3 min-h-[36px] rounded-lg text-xs font-semibold transition-colors';
  const soft = `${btn} bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white`;
  tbody.innerHTML = brands.map(b => {
    const renaming = b.id === renamingBrandId;
    const nameCell = renaming
      ? `<input id="brand-rename-input" type="text" maxlength="50" value="${escapeAttr(b.name)}"
           onkeydown="if (event.key === 'Enter') saveRenameBrand(${b.id}); if (event.key === 'Escape') cancelRenameBrand()"
           class="form-inp w-full max-w-xs bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5 text-sm"/>`
      : escapeHtml(b.name);
    const actions = renaming
      ? `<button onclick="saveRenameBrand(${b.id})" class="${btn} bg-indigo-500 hover:bg-indigo-600 text-white">Save</button>
         <button onclick="cancelRenameBrand()" class="${soft}">Cancel</button>`
      : `<button onclick="startRenameBrand(${b.id})" class="${soft}">Rename</button>
         ${moreMenuHtml(`brand-${b.id}`, b.name, [
           { label: b.logoUrl ? 'Change logo' : 'Add logo', onclick: `pickBrandLogo(${b.id})` },
           ...(b.logoUrl ? [{ label: 'Remove logo', onclick: `removeBrandLogo(${b.id})` }] : []),
           { label: 'Delete', onclick: `deleteBrand(${b.id})`, danger: true },
         ])}`;
    // An OFF brand reads as muted text (not a faded row: fading would drop the contrast below AA).
    const nameClass = b.isActive ? 'text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-300';
    return `
      <tr class="border-t border-gray-100 dark:border-neutral-600">
        <td class="px-5 py-3" data-label="">${brandLogoHtml(b)}</td>
        <td class="px-3 py-3.5 text-sm font-medium ${nameClass}" data-label="Brand">${nameCell}${b.isActive ? '' : ' <span class="ml-1 text-[10px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-neutral-600 dark:text-white">Off</span>'}</td>
        <td class="px-3 py-3.5 text-sm text-gray-500 dark:text-white" data-label="Products">${b.productCount}</td>
        <td class="px-3 py-3.5" data-label="Status">${brandSwitchHtml(b)}</td>
        <td class="px-3 py-3.5" data-label="Actions"><div class="flex flex-wrap items-center gap-1">${actions}</div></td>
      </tr>`;
  }).join('');

  if (renamingBrandId !== null) {
    const input = document.getElementById('brand-rename-input');
    if (input) { input.focus(); input.select(); }
  }
}

function addBrand() {
  const input = document.getElementById('brand-add-name');
  const name = input.value.trim();
  if (!name) { toast('Type a brand name.'); return; }

  // Multipart (not JSON) so the optional logo travels in the same request as the name.
  const form = new FormData();
  form.append('name', name);
  const logo = document.getElementById('brand-add-logo').files[0];
  if (logo) form.append('logo', logo);

  apiFetch('/admin/brands', { method: 'POST', body: form })
    .then(created => {
      brands.push(created);
      sortBrands();
      input.value = '';
      clearNewBrandLogo();
      renderBrandsTable();
      renderBrandSelects();
      toast('Brand added!');
    })
    .catch(e => toastError(e, 'Failed to add brand.'));
}

function startRenameBrand(id) {
  renamingBrandId = id;
  renderBrandsTable();
}

function cancelRenameBrand() {
  renamingBrandId = null;
  renderBrandsTable();
}

function saveRenameBrand(id) {
  const name = document.getElementById('brand-rename-input').value.trim();
  if (!name) { toast('Type a brand name.'); return; }

  apiFetch(`/admin/brands/${id}`, { method: 'PUT', body: JSON.stringify({ name }) })
    .then(updated => {
      const b = brands.find(x => x.id === id);
      if (b) Object.assign(b, updated);
      sortBrands();
      renamingBrandId = null;
      // Products carry the brand name, so the products table must show the new one too.
      products.forEach(p => { if (p.brandId === id) p.brand = updated.name; });
      renderBrandSelects();
      refreshAll();
      renderBrandsTable();
      toast('Brand renamed!');
    })
    .catch(e => toastError(e, 'Failed to rename brand.'));
}

// Asks first. A brand that still has products cannot be deleted (the server refuses too), so the owner is told why
// up front, with only a Close button, instead of being asked a question whose answer cannot matter.
async function deleteBrand(id) {
  const b = brands.find(x => x.id === id);
  if (!b) return;
  if (b.productCount > 0) {
    await confirmAction({
      title: `Can't delete ${b.name}`,
      message: `${b.name} still has ${b.productCount} ${b.productCount === 1 ? 'product' : 'products'}. Move or delete them first.`,
      confirmLabel: null,
    });
    return;
  }
  const ok = await confirmAction({
    title: `Delete ${b.name}?`,
    message: `${b.name} and its logo will be removed. This cannot be undone.`,
    confirmLabel: 'Delete brand',
    danger: true,
  });
  if (!ok) return;
  return apiFetch(`/admin/brands/${id}`, { method: 'DELETE' })
    .then(() => {
      brands = brands.filter(b => b.id !== id);
      renderBrandsTable();
      renderBrandSelects();
      toast('Brand deleted.');
    })
    .catch(e => toastError(e, 'Failed to delete brand.'));
}

/* ── Product photos (the edit window and the Add Product form) ── */
const PRODUCT_PHOTO_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
const PRODUCT_PHOTO_MAX_BYTES = 800 * 1024; // the live nginx refuses request bodies over 1 MB by default
const PRODUCT_PHOTO_PROBLEM = 'The picture must be a PNG, JPG or WebP image under 800 KB.';
let newProductPhotoUrl = null; // object URL of the preview in the Add Product form (revoked when replaced)

// Quick feedback before uploading; the server stays the authority (it checks the real content and the size in pixels).
function productPhotoProblem(file) {
  return !PRODUCT_PHOTO_TYPES.includes(file.type) || file.size > PRODUCT_PHOTO_MAX_BYTES ? PRODUCT_PHOTO_PROBLEM : null;
}

// A small square of the product's photo, or the shared neutral placeholder (also when the photo fails to load).
function productThumbHtml(p, sizeClass = 'w-10 h-10') {
  const image = safeImageUrl(p.image);
  const inner = image
    ? `<img src="${escapeAttr(image)}" alt="" loading="lazy" class="w-full h-full object-cover"
        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">${productPlaceholderHTML(p, { hidden: true, compact: true })}`
    : productPlaceholderHTML(p, { compact: true });
  return `<span class="relative ${sizeClass} shrink-0 rounded-lg overflow-hidden border border-gray-200 dark:border-neutral-600 flex items-center justify-center">${inner}</span>`;
}

// Edit window: show the product's current photo, and "Remove photo" only when there is one.
function renderEditPhoto(p) {
  document.getElementById('m-photo-preview').innerHTML = productThumbHtml(p, 'w-16 h-16');
  document.getElementById('m-photo-remove').classList.toggle('hidden', !p.image);
  document.getElementById('m-photo-choose').textContent = p.image ? 'Change photo' : 'Choose photo';
}

function productPhotoPicked(input) {
  const file = input.files[0];
  input.value = ''; // so picking the same file again still fires onchange
  if (!file || editingId === null) return;

  const problem = productPhotoProblem(file);
  if (problem) { toast(problem); return; }

  const id = editingId;
  uploadProductPhoto(id, file)
    .then(updated => { if (editingId === id) renderEditPhoto(updated); toast('Photo updated.'); })
    .catch(e => toastError(e, 'Failed to upload the photo.'));
}

// Upload one picture for a product and put the saved product (with its new address) into the list.
function uploadProductPhoto(id, file) {
  const form = new FormData();
  form.append('image', file);

  return apiFetch(`/admin/products/${id}/image`, { method: 'POST', body: form })
    .then(updated => {
      const p = products.find(x => x.id === updated.id);
      if (p) Object.assign(p, updated);
      renderProductsTable();
      return updated;
    });
}

function removeProductPhoto() {
  const id = editingId;
  if (id === null) return;

  apiFetch(`/admin/products/${id}/image`, { method: 'DELETE' })
    .then(updated => {
      const p = products.find(x => x.id === updated.id);
      if (p) Object.assign(p, updated);
      renderProductsTable();
      if (editingId === id) renderEditPhoto(updated);
      toast('Photo removed.');
    })
    .catch(e => toastError(e, 'Failed to remove the photo.'));
}

// Add Product form: show the chosen picture, or refuse a bad file straight away. It is uploaded after the product is saved.
function previewNewProductPhoto(input) {
  const file = input.files[0];
  if (!file) { clearNewProductPhoto(); return; }

  const problem = productPhotoProblem(file);
  if (problem) { toast(problem); clearNewProductPhoto(); return; }

  if (newProductPhotoUrl) URL.revokeObjectURL(newProductPhotoUrl);
  newProductPhotoUrl = URL.createObjectURL(file);
  // Built here, not with productThumbHtml(): that one only accepts web and site addresses, and this is a blob: address.
  document.getElementById('f-photo-preview').innerHTML =
    `<span class="relative w-16 h-16 shrink-0 rounded-lg overflow-hidden border border-gray-200 dark:border-neutral-600 flex"><img src="${escapeAttr(newProductPhotoUrl)}" alt="" class="w-full h-full object-cover"></span>`;
  document.getElementById('f-photo-label').textContent = file.name; // textContent: the file name is not ours
}

function clearNewProductPhoto() {
  const input = document.getElementById('f-photo-input');
  if (input) input.value = '';
  if (newProductPhotoUrl) { URL.revokeObjectURL(newProductPhotoUrl); newProductPhotoUrl = null; }
  const preview = document.getElementById('f-photo-preview');
  if (preview) preview.innerHTML = productThumbHtml({}, 'w-16 h-16');
  const label = document.getElementById('f-photo-label');
  if (label) label.textContent = 'Choose photo';
}

/* ── Brand ON/OFF switch and logos ── */
const BRAND_LOGO_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
const BRAND_LOGO_MAX_BYTES = 800 * 1024; // the live nginx refuses request bodies over 1 MB by default
const BRAND_LOGO_PROBLEM = 'The logo must be a PNG, JPG or WebP image under 800 KB.';
let brandLogoTargetId = null;   // the row whose "Change logo" opened the shared file picker
let newBrandLogoUrl = null;     // object URL of the preview in the Add Brand form (revoked when replaced)

// Quick feedback before uploading; the server stays the authority (it checks the real content).
function brandLogoProblem(file) {
  return !BRAND_LOGO_TYPES.includes(file.type) || file.size > BRAND_LOGO_MAX_BYTES ? BRAND_LOGO_PROBLEM : null;
}

// Round thumbnail, or the brand's first letter on a tinted circle. An OFF brand's picture is dimmed.
function brandLogoHtml(b) {
  const size = 'w-9 h-9 rounded-full shrink-0';
  if (b.logoUrl) {
    return `<img src="${escapeAttr(b.logoUrl)}" alt="" loading="lazy"
      class="${size} object-cover border border-gray-200 dark:border-neutral-600 ${b.isActive ? '' : 'opacity-50 grayscale'}">`;
  }
  return `<span class="${size} bg-indigo-50 text-indigo-600 flex items-center justify-center text-sm font-bold ${b.isActive ? '' : 'opacity-50'}"
    aria-hidden="true">${escapeHtml(b.name.charAt(0).toUpperCase())}</span>`;
}

// The switch carries the words On/Off as well as its position, so it never relies on colour alone.
function brandSwitchHtml(b) {
  const on = b.isActive;
  return `<button type="button" role="switch" aria-checked="${on}" aria-label="${escapeAttr(b.name)} is shown in the shop" onclick="toggleBrand(${b.id})"
      class="brand-switch ${on ? 'is-on' : 'is-off'} inline-flex items-center gap-2 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
      <span class="brand-switch-track"><span class="brand-switch-knob"></span></span>
      <span class="text-xs font-semibold text-gray-700 dark:text-white">${on ? 'On' : 'Off'}</span>
    </button>`;
}

function toggleBrand(id) {
  const b = brands.find(x => x.id === id);
  if (!b) return;

  apiFetch(`/admin/brands/${id}`, { method: 'PUT', body: JSON.stringify({ is_active: !b.isActive }) })
    .then(updated => {
      Object.assign(b, updated);
      products.forEach(p => { if (p.brandId === id) p.brandActive = updated.isActive; });
      renderBrandsTable();
      renderBrandSelects();
      refreshAll();
      const n = updated.productCount;
      toast(updated.isActive
        ? `${escapeHtml(updated.name)} is ON again.`
        : `${escapeHtml(updated.name)} is OFF. Its ${n} ${n === 1 ? 'product is' : 'products are'} hidden from the shop.`);
    })
    .catch(e => toastError(e, 'Failed to change the brand.'));
}

function pickBrandLogo(id) {
  brandLogoTargetId = id;
  document.getElementById('brand-logo-input').click();
}

function brandLogoPicked(input) {
  const file = input.files[0];
  input.value = ''; // so picking the same file again still fires onchange
  if (!file || brandLogoTargetId === null) return;

  const problem = brandLogoProblem(file);
  if (problem) { toast(problem); return; }
  uploadBrandLogo(brandLogoTargetId, file);
}

function uploadBrandLogo(id, file) {
  const form = new FormData();
  form.append('logo', file);

  apiFetch(`/admin/brands/${id}/logo`, { method: 'POST', body: form })
    .then(updated => {
      const b = brands.find(x => x.id === id);
      if (b) Object.assign(b, updated);
      renderBrandsTable();
      toast('Logo updated.');
    })
    .catch(e => toastError(e, 'Failed to upload the logo.'));
}

function removeBrandLogo(id) {
  apiFetch(`/admin/brands/${id}/logo`, { method: 'DELETE' })
    .then(updated => {
      const b = brands.find(x => x.id === id);
      if (b) Object.assign(b, updated);
      renderBrandsTable();
      toast('Logo removed.');
    })
    .catch(e => toastError(e, 'Failed to remove the logo.'));
}

// Add Brand form: show the chosen picture in the round preview, or refuse a bad file straight away.
function previewNewBrandLogo(input) {
  const file = input.files[0];
  if (!file) { clearNewBrandLogo(); return; }

  const problem = brandLogoProblem(file);
  if (problem) { toast(problem); clearNewBrandLogo(); return; }

  if (newBrandLogoUrl) URL.revokeObjectURL(newBrandLogoUrl);
  newBrandLogoUrl = URL.createObjectURL(file);
  const preview = document.getElementById('brand-add-preview');
  preview.dataset.empty ??= preview.innerHTML; // remember the placeholder icon once
  preview.innerHTML = `<img src="${escapeAttr(newBrandLogoUrl)}" alt="" class="w-8 h-8 rounded-full object-cover">`;
  document.getElementById('brand-add-logo-label').textContent = file.name; // textContent: the file name is not ours
}

function clearNewBrandLogo() {
  document.getElementById('brand-add-logo').value = '';
  if (newBrandLogoUrl) { URL.revokeObjectURL(newBrandLogoUrl); newBrandLogoUrl = null; }
  const preview = document.getElementById('brand-add-preview');
  if (preview.dataset.empty) preview.innerHTML = preview.dataset.empty;
  document.getElementById('brand-add-logo-label').textContent = 'Choose logo (optional)';
}

/* ── Orders (real orders placed in the store — this view was the "History" placeholder) ── */
let orders = [];
let ordersLoaded = false;

const ORDER_STATUS_BADGE = { pending: 'badge-low', paid: 'badge-paid', delivered: 'badge-in', cancelled: 'badge-out' };
const ORDER_PAYMENT_LABEL = { aba: 'ABA transfer', cod: 'Cash on delivery' };
// Same transitions the server allows (ChangeOrderStatus); the server stays the authority.
const ORDER_NEXT_STATUSES = { pending: ['paid', 'delivered', 'cancelled'], paid: ['delivered', 'cancelled'] };
const ORDER_ACTION_LABEL = { paid: 'Mark paid', delivered: 'Mark delivered', cancelled: 'Cancel' };

function loadOrders() {
  apiFetch('/admin/orders')
    .then(data => { orders = data; ordersLoaded = true; renderHistoryTable(); })
    .catch(() => toast('Failed to load orders.'));
}

function renderHistoryTable() {
  const empty = document.getElementById('history-empty');
  const tbody = document.getElementById('history-tbody');
  if (!tbody || !ordersLoaded) return;

  let list = orders;
  if (ordersQ) {
    const q = ordersQ.toLowerCase();
    list = list.filter(o => [o.number, o.customer && o.customer.name, o.customer && o.customer.email, ...o.items.map(i => i.name)]
      .some(v => (v || '').toLowerCase().includes(q)));
  }

  if (list.length === 0) {
    tbody.innerHTML = '';
    document.getElementById('history-empty-title').textContent = orders.length === 0 ? 'No orders yet' : 'No matching orders';
    document.getElementById('history-empty-hint').textContent = orders.length === 0
      ? 'Orders placed in the store will show up here.'
      : 'Try adjusting your search.';
    empty.classList.remove('hidden');
    return;
  }
  empty.classList.add('hidden');

  // Every customer-supplied value (names, email, phone, address, product names) goes through escapeHtml.
  tbody.innerHTML = list.map(o => {
    const actions = (ORDER_NEXT_STATUSES[o.status] || []).map(s => `
      <button onclick="changeOrderStatus(${Number(o.id)}, '${s}', this)"
        class="text-xs font-semibold ${s === 'cancelled' ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-indigo-50 text-indigo-600 hover:bg-indigo-100'} px-2.5 py-1.5 rounded-lg transition-colors disabled:opacity-50 whitespace-nowrap">
        ${ORDER_ACTION_LABEL[s]}
      </button>`).join('');
    const customer = o.customer
      ? `<p class="font-medium text-gray-900 dark:text-white">${escapeHtml(o.customer.name)}</p>
         <p class="text-xs text-gray-400">${escapeHtml(o.customer.email)}</p>`
      : `<p class="font-medium text-gray-400 italic">Deleted account</p>`;
    return `
    <tr class="trow border-b border-gray-50 dark:border-neutral-600 last:border-0 align-top">
      <td class="px-5 py-3 text-sm font-semibold text-gray-700 dark:text-white whitespace-nowrap">${escapeHtml(o.number)}</td>
      <td class="px-3 py-3 text-sm">
        ${customer}
        <p class="text-xs text-gray-500 dark:text-gray-300 mt-1">${escapeHtml(o.phone)}</p>
        <p class="text-xs text-gray-500 dark:text-gray-300 whitespace-pre-line">${escapeHtml(o.address)}</p>
      </td>
      <td class="px-3 py-3 text-sm text-gray-700 dark:text-white hidden sm:table-cell">
        ${o.items.map(i => `<p>${Number(i.quantity)} × ${escapeHtml(i.name)}</p>`).join('')}
      </td>
      <td class="px-3 py-3 text-sm font-semibold text-red-500 whitespace-nowrap">${formatMoney(o.total)}</td>
      <td class="px-3 py-3 text-sm text-gray-700 dark:text-white hidden md:table-cell">${escapeHtml(ORDER_PAYMENT_LABEL[o.payment_method] || o.payment_method)}</td>
      <td class="px-3 py-3"><span class="${ORDER_STATUS_BADGE[o.status] || 'badge-low'} text-[10px] font-semibold px-2 py-0.5 rounded-full capitalize">${escapeHtml(o.status)}</span></td>
      <td class="px-3 py-3 text-sm text-gray-400 hidden md:table-cell">${formatMessageDate(o.created_at)}</td>
      <td class="px-3 py-3"><div class="flex flex-wrap gap-1.5">${actions}</div></td>
    </tr>`;
  }).join('');
}

function changeOrderStatus(id, status, btn) {
  if (btn) btn.disabled = true;
  apiFetch(`/admin/orders/${id}`, { method: 'PUT', body: JSON.stringify({ status }) })
    .then(res => {
      const i = orders.findIndex(o => o.id === id);
      if (i !== -1) orders[i] = res.order;
      renderHistoryTable();
      toast(`${escapeHtml(res.order.number)} marked ${status}`);
      if (status === 'cancelled') init(); // stock went back up — refresh the product numbers
    })
    .catch(e => {
      if (btn) btn.disabled = false;
      toast(escapeHtml(e.message));
    });
}

/* ── Quick qty ── */
function quickQty(id, delta) {
  const p = products.find(x => x.id === id);
  if (!p) return;
  const newQty = Math.max(0, p.qty + delta);
  apiFetch(`/admin/products/${id}`, { method: 'PUT', body: JSON.stringify({ qty: newQty }) })
    .then(updated => {
      Object.assign(p, updated);
      refreshAll();
      toast(`${p.name} qty → ${p.qty}`);
    })
    .catch(() => toast('Failed to update quantity.'));
}

/* ── Filter table ── */
function filterByStatus(status) {
  tableFilter = status;
  document.querySelectorAll('.tab-btn').forEach(b => {
    const active = b.dataset.tab === status;
    b.classList.toggle('active-tab', active);
    b.classList.toggle('text-indigo-600', active);
    b.classList.toggle('text-gray-500', !active);
  });
  renderProductsTable();
}

/* ── Search: one box in the top bar, but each page keeps its own text and its own hint ──
   Only Products and Orders have a search; the box is hidden on every other page. */
function searchHintFor(view) {
  if (view === 'products') return 'Search products, brands, categories…';
  if (view === 'history') return 'Search orders, customers, items…';
  return null;
}

function updateSearchBox(view) {
  const box = document.getElementById('topbar-search');
  const input = document.getElementById('table-search');
  const hint = searchHintFor(view);
  // "hidden" and "flex" are both display classes, so exactly one of them is on at a time.
  box.classList.toggle('hidden', hint === null);
  box.classList.toggle('flex', hint !== null);
  if (hint === null) return;
  input.placeholder = hint;
  input.value = view === 'history' ? ordersQ : productsQ;
}

function filterTable(q) {
  if (currentView === 'products') { productsQ = q; renderProductsTable(); }
  else if (currentView === 'history') { ordersQ = q; renderHistoryTable(); }
}

/* ── Edit modal ── */
function openEdit(id) {
  editingId = id;
  const p = products.find(x => x.id === id);
  document.getElementById('m-name').value = p.name;
  document.getElementById('m-price').value = p.price;
  document.getElementById('m-qty').value = p.qty;
  document.getElementById('m-desc').value = p.desc || '';
  document.getElementById('m-trending').checked = p.trending;
  renderEditPhoto(p);
  renderBrandSelects(); // adds this product's own brand to the list if it is OFF
  renderCategorySelects(); // likewise for this product's own category (categories.js)
  setSelectValue('m-brand', p.brandId);
  setSelectValue('m-category', p.category); // a legacy category that is not in the list leaves the placeholder
  document.getElementById('edit-modal').classList.remove('hidden');
}

function closeModal() {
  document.getElementById('edit-modal').classList.add('hidden');
  editingId = null;
}

// Select `value` in the <select> with this id if it has such an option, otherwise show its placeholder.
function setSelectValue(id, value) {
  const select = document.getElementById(id);
  select.value = [...select.options].some(o => o.value === String(value)) ? String(value) : '';
}

function saveModal() {
  const p = products.find(x => x.id === editingId);
  if (!p) return;
  const brandId = parseInt(document.getElementById('m-brand').value);
  const category = document.getElementById('m-category').value;
  if (isNaN(brandId) || !category) { toast('Choose a brand and a category.'); return; }
  const payload = {
    name: document.getElementById('m-name').value.trim() || p.name,
    price: parseFloat(document.getElementById('m-price').value) || p.price,
    qty: parseInt(document.getElementById('m-qty').value) || 0,
    desc: document.getElementById('m-desc').value.trim(),
    trending: document.getElementById('m-trending').checked,
    brand_id: brandId,
    category,
  };
  apiFetch(`/admin/products/${editingId}`, { method: 'PUT', body: JSON.stringify(payload) })
    .then(updated => {
      Object.assign(p, updated);
      refreshAll();
      closeModal();
      toast('Product updated successfully!');
    })
    .catch(e => toastError(e, 'Failed to save changes.'));
}

/* ── Restock modal ── */
function openRestock(id) {
  restockId = id;
  const p = products.find(x => x.id === id);
  document.getElementById('rs-name').textContent = p.name;
  document.getElementById('rs-current').textContent = p.qty;
  document.getElementById('rs-qty').value = p.qty;
  document.getElementById('restock-modal').classList.remove('hidden');
}

function closeRestockModal() {
  document.getElementById('restock-modal').classList.add('hidden');
  restockId = null;
}

function setRestockQty(add) {
  const p = products.find(x => x.id === restockId);
  if (!p) return;
  document.getElementById('rs-qty').value = p.qty + add;
}

function confirmRestock() {
  const p = products.find(x => x.id === restockId);
  if (!p) return;
  const newQty = parseInt(document.getElementById('rs-qty').value);
  if (isNaN(newQty) || newQty < 0) return;
  apiFetch(`/admin/products/${restockId}`, { method: 'PUT', body: JSON.stringify({ qty: newQty }) })
    .then(updated => {
      Object.assign(p, updated);
      refreshAll();
      closeRestockModal();
      toast(`✅ ${p.name} restocked to ${newQty} units`);
    })
    .catch(() => toast('Failed to restock.'));
}

// Sets EVERY out-of-stock product (every brand, whatever the Brand drop-down says) to 20, after the owner has seen
// which products will change. Whatever happens, the table is refreshed so it shows what really changed.
async function showBulkRestock() {
  const outOfStock = products.filter(p => statusOf(p) === 'out');
  if (outOfStock.length === 0) { toast('No out-of-stock items to restock!'); return; }

  const count = outOfStock.length;
  const noun = count === 1 ? 'product' : 'products';
  const ok = await confirmAction({
    title: `Restock ${count} out-of-stock ${noun}?`,
    message: 'Each one will be set to 20 units. This includes every brand, whatever brand is chosen.',
    items: outOfStock.map(p => ({ label: p.name, detail: '0 → 20' })),
    confirmLabel: `Restock ${count} ${noun}`,
  });
  if (!ok) return;

  const results = await Promise.allSettled(outOfStock.map(p =>
    apiFetch(`/admin/products/${p.id}`, { method: 'PUT', body: JSON.stringify({ qty: 20 }) })
      .then(updated => Object.assign(p, updated))
  ));
  refreshAll();
  toast(results.some(r => r.status === 'rejected')
    ? 'Some items failed to restock.'
    : `✅ Restocked ${count} items to 20 units each`);
}

/* ── Delete a product (asks first) ── */
async function deleteProduct(id) {
  const p = products.find(x => x.id === id);
  if (!p) return;
  const ok = await confirmAction({
    title: 'Delete product?',
    message: `${p.name} will be removed from your catalog for good. This cannot be undone.`,
    confirmLabel: 'Delete product',
    danger: true,
  });
  if (!ok) return;
  return apiFetch(`/admin/products/${id}`, { method: 'DELETE' })
    .then(() => {
      products = products.filter(x => x.id !== id);
      refreshAll();
      toast('Product deleted.');
    })
    .catch(() => toast('Failed to delete product.'));
}

/* ── The top-bar button follows the page ──
   Each page offers the one action that belongs to it, and pages with none (Add Product, Messages, Sales Report) show
   no button. Brands, Categories and Admins already have their add form at the top of the page, so there the button
   puts the cursor in that form. */
function headerActionFor(view) {
  switch (view) {
    case 'dashboard':
    case 'products': return { label: 'Add product', icon: 'plus' };
    case 'brands': return { label: 'Add brand', icon: 'plus' };
    case 'categories': return { label: 'Add category', icon: 'plus' };
    case 'admins': return { label: 'Add admin', icon: 'plus' };
    case 'history': return { label: 'Refresh', icon: 'refresh' };
    default: return null;
  }
}

function updateHeaderAction(view) {
  const button = document.getElementById('header-action');
  if (!button) return;
  const action = headerActionFor(view);
  button.classList.toggle('hidden', !action);
  if (!action) return;
  const path = action.icon === 'refresh'
    ? 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15'
    : 'M12 4v16m8-8H4';
  document.getElementById('header-action-icon').innerHTML =
    `<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="${path}"/></svg>`;
  document.getElementById('header-action-label').textContent = action.label;
  button.setAttribute('aria-label', action.label); // the words are hidden on a phone, the icon stays
}

function runHeaderAction() {
  const focusForm = id => {
    const field = document.getElementById(id);
    if (!field) return;
    if (field.scrollIntoView) field.scrollIntoView({ block: 'center', behavior: 'smooth' });
    field.focus({ preventScroll: true });
  };
  switch (currentView) {
    case 'dashboard':
    case 'products': showView('add'); break;
    case 'brands': focusForm('brand-add-name'); break;
    case 'categories': focusForm('category-add-name'); break;
    case 'admins': focusForm('admin-add-name'); break;
    case 'history': loadOrders(); break;
  }
}

/* ── Add product form ── */
function showView(view) {
  // The Admins page is only sent to owners; for anyone else asking for it changes nothing (no blank page).
  if (!document.getElementById(`view-${view}`)) return;

  ['dashboard','products','add','history','messages','brands','categories','admins','report'].forEach(v => {
    const panel = document.getElementById(`view-${v}`);
    if (!panel) return;
    panel.classList.toggle('hidden', v !== view);
    const nav = document.getElementById(`nav-${v}`);
    if (nav) nav.classList.toggle('active', v === view);
  });
  currentView = view;
  updateHeaderAction(view);
  const titles = {dashboard:'Dashboard',products:'Products',add:'Add Product',history:'Orders',messages:'Messages',brands:'Brands',categories:'Categories',admins:'Admins',report:'Sales Report'};
  document.getElementById('page-title').textContent = titles[view] || '';
  updateSearchBox(view);

  if (view === 'dashboard' && typeof loadDashboardSales === 'function') loadDashboardSales(); // analytics.js loads after this file; reload so new orders show
  if (view === 'add' && !editingId) resetAddForm();
  if (view === 'messages' && !messagesLoaded) { messagesLoaded = true; loadMessages(); }
  if (view === 'history') loadOrders(); // reload on every open so new orders appear
  if (view === 'brands') { renamingBrandId = null; renderBrandsTable(); loadBrands(); } // reload so product counts are current
  if (view === 'categories' && typeof initCategories === 'function') initCategories(); // categories.js loads after this file
  if (view === 'admins' && typeof initAdmins === 'function') initAdmins(); // admins.js loads after this file
  if (view === 'report' && typeof initSalesReport === 'function') initSalesReport(); // sales-report.js loads after this file

  // Auto-close the mobile sidebar after navigating so its overlay doesn't
  // keep blocking the view that was just opened.
  if (window.innerWidth < 1024 && typeof closeSidebar === 'function') closeSidebar();
}

function resetAddForm() {
  document.getElementById('edit-id').value = '';
  document.getElementById('f-name').value = '';
  document.getElementById('f-brand').value = '';
  cancelNewBrand();
  document.getElementById('f-category').value = '';
  cancelNewCategory(); // categories.js: hides the "+ Add new category…" box
  document.getElementById('f-price').value = '';
  document.getElementById('f-qty').value = '';
  document.getElementById('f-desc').value = '';
  document.getElementById('f-trending').checked = false;
  clearNewProductPhoto();
  document.getElementById('form-title').textContent = 'Add New Product';
  document.getElementById('form-btn-text').textContent = 'Add Product';
  document.getElementById('form-error').classList.add('hidden');
  editingId = null;
}

function cancelEdit() {
  resetAddForm();
  showView('products');
}

function submitProductForm() {
  const name     = document.getElementById('f-name').value.trim();
  const brandId  = parseInt(document.getElementById('f-brand').value); // NaN for the placeholder or "+ Add new brand…"
  const category = document.getElementById('f-category').value;
  const price    = parseFloat(document.getElementById('f-price').value);
  const qty      = parseInt(document.getElementById('f-qty').value);
  const desc     = document.getElementById('f-desc').value.trim();
  const trending = document.getElementById('f-trending').checked;
  const errEl    = document.getElementById('form-error');

  if (!name || isNaN(brandId) || !category || category === '__new__' || isNaN(price) || isNaN(qty)) {
    errEl.textContent = 'Please fill in all required fields (name, brand, category, price, qty).';
    errEl.classList.remove('hidden');
    return;
  }
  errEl.classList.add('hidden');

  const payload = {name, brand_id: brandId, category, price, qty, desc, trending};

  if (editingId) {
    apiFetch(`/admin/products/${editingId}`, { method: 'PUT', body: JSON.stringify(payload) })
      .then(updated => {
        const p = products.find(x => x.id === editingId);
        if (p) Object.assign(p, updated);
        toast('Product updated!');
        refreshAll();
        resetAddForm();
        showView('products');
      })
      .catch(e => {
        errEl.textContent = e.message || 'Failed to save product. Please try again.';
        errEl.classList.remove('hidden');
      });
  } else {
    const photo = document.getElementById('f-photo-input').files[0] || null; // read now: resetAddForm() clears the field
    apiFetch('/admin/products', { method: 'POST', body: JSON.stringify(payload) })
      .then(created => {
        products.push(created);
        toast('Product added to catalog!');
        refreshAll();
        resetAddForm();
        showView('products');
        if (photo) {
          uploadProductPhoto(created.id, photo)
            .then(() => toast('Product added to catalog with its photo!'))
            .catch(e => toast(`Product added, but its photo was not saved: ${escapeHtml((e && e.message) || 'upload failed')} Add it from Edit.`));
        }
      })
      .catch(e => {
        errEl.textContent = e.message || 'Failed to add product. Please try again.';
        errEl.classList.remove('hidden');
      });
  }
}

/* ── Sidebar toggle (mobile) ── */
function toggleSidebar() {
  const s = document.getElementById('sidebar');
  const o = document.getElementById('mob-overlay');
  s.classList.toggle('-translate-x-full');
  o.classList.toggle('hidden');
}
/* ── Toast ── */
let toastTimer = null;
function toast(msg) {
  const el = document.getElementById('admin-toast');
  el.innerHTML = `<div class="toast-enter bg-gray-900 text-white text-sm px-5 py-3 rounded-full shadow-lg">${msg}</div>`;
  // Cancel the previous message's timer, or it would wipe this newer message early.
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.innerHTML = '', 2800);
}

/* ── Shared confirmation dialog ──
   One dialog for every risky action (Bulk Restock, deletes): it says what will happen, lists what is affected
   and waits. confirmAction() resolves true on Confirm and false on Cancel, Escape or a click outside the card.
   options: { title, message, items: [{ label, detail }], confirmLabel (null = information only), danger } */
let confirmResolve = null;   // answers the open dialog's promise; null while no dialog is waiting
let confirmOpener = null;    // what had the focus before the dialog opened, so it gets it back

function confirmDialogHtml({ title, message, items = [], confirmLabel = 'Confirm', danger = false }) {
  const maxItems = 8; // a longer list shows its first 8 and sums up the rest as "and N more"
  const shown = items.slice(0, maxItems);
  const rest = items.length - shown.length;
  const list = shown.length
    ? `<ul class="text-left text-sm text-gray-700 dark:text-gray-200 bg-gray-50 dark:bg-neutral-800 rounded-xl px-4 py-1 mb-4 max-h-48 overflow-y-auto divide-y divide-gray-100 dark:divide-neutral-600">
        ${shown.map(i => `<li class="flex items-center justify-between gap-3 py-2"><span class="truncate">${escapeHtml(i.label)}</span>${i.detail ? `<span class="shrink-0 text-xs font-semibold text-gray-500 dark:text-gray-300">${escapeHtml(i.detail)}</span>` : ''}</li>`).join('')}
      </ul>${rest > 0 ? `<p class="text-xs text-gray-500 dark:text-gray-300 -mt-2 mb-4">and ${rest} more</p>` : ''}`
    : '';
  const icon = danger
    ? '<div class="w-14 h-14 bg-red-50 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl" aria-hidden="true">⚠️</div>'
    : '';
  const ring = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2';
  const confirmButton = confirmLabel === null ? '' : `
      <button type="button" id="confirm-ok" onclick="answerConfirm(true)"
        class="flex-1 ${danger ? 'bg-red-500 hover:bg-red-600' : 'bg-indigo-500 hover:bg-indigo-600'} text-white font-semibold py-2.5 rounded-xl text-sm transition-colors ${ring}">${escapeHtml(confirmLabel)}</button>`;
  return `${icon}
    <h3 id="confirm-title" class="font-display font-bold text-lg text-gray-900 dark:text-white mb-2">${escapeHtml(title)}</h3>
    <p class="text-gray-500 dark:text-gray-300 text-sm mb-4">${escapeHtml(message)}</p>
    ${list}
    <div class="flex gap-3">${confirmButton}
      <button type="button" id="confirm-cancel" onclick="answerConfirm(false)"
        class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 dark:bg-neutral-600 dark:hover:bg-neutral-500 dark:text-white font-semibold py-2.5 rounded-xl text-sm transition-colors ${ring}">${confirmLabel === null ? 'Close' : 'Cancel'}</button>
    </div>`;
}

function confirmAction(options) {
  if (confirmResolve) answerConfirm(false); // one dialog at a time: an older one counts as cancelled
  confirmOpener = document.activeElement || null;
  document.getElementById('confirm-body').innerHTML = confirmDialogHtml(options);
  document.getElementById('confirm-modal').classList.remove('hidden');
  // A dangerous or information-only dialog starts on Cancel/Close so Enter can never delete by accident.
  const startOn = options.confirmLabel !== null && !options.danger ? 'confirm-ok' : 'confirm-cancel';
  document.getElementById(startOn)?.focus();
  return new Promise(resolve => { confirmResolve = resolve; });
}

function answerConfirm(accepted) {
  if (!confirmResolve) return; // nothing is waiting: a double click on Confirm lands here
  const resolve = confirmResolve;
  confirmResolve = null;
  for (const id of ['confirm-ok', 'confirm-cancel']) {
    const button = document.getElementById(id);
    if (button) button.disabled = true;
  }
  document.getElementById('confirm-modal').classList.add('hidden');
  const opener = confirmOpener;
  confirmOpener = null;
  if (opener && typeof opener.focus === 'function') opener.focus();
  resolve(accepted === true);
}

function confirmKeydown(event) {
  if (event.key === 'Escape' && confirmResolve) answerConfirm(false);
}
document.addEventListener('keydown', confirmKeydown);

/* ── Fix sidebar on desktop ── */
window.addEventListener('resize', () => {
  if (window.innerWidth >= 1024) {
    document.getElementById('sidebar').classList.remove('-translate-x-full');
    document.getElementById('mob-overlay').classList.add('hidden');
  }
});
if (window.innerWidth < 1024) {
  document.getElementById('sidebar').classList.add('-translate-x-full');
}

  // Dark theme toggle
    function initTheme() {
    if (localStorage.getItem('theme') === 'dark') {
      document.documentElement.classList.add('dark');
    } else {
      document.documentElement.classList.remove('dark');
    }
  }
  initTheme(); // Run immediately to prevent flash of wrong theme

  function toggleTheme() {
    document.documentElement.classList.toggle('dark');
    if (document.documentElement.classList.contains('dark')) {
      localStorage.setItem('theme', 'dark');
    } else {
      localStorage.setItem('theme', 'light');
    }
  }

/* ── Boot ── */
init();
