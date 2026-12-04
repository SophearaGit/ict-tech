/* ═══════════════════════════════════════════════════════════════════
    shop.js  —  ICTTech Shop Logic
    Depends on: products-data.js (loaded before this file)
═══════════════════════════════════════════════════════════════════ */

/* ── State ── */
let filteredList     = [...PRODUCTS];
let activeCategory   = "all";      // "all" | category slug
let activeBrand      = "all";      // "all" | brand id (lowercase)
let activeStatus     = "all";      // "all" | "trending"
let activePriceRange = "all";      // "all" | "under500" | "500to1000" | "above1000"
let currentSort      = "default";

/* ══════════════════════════════════════════════════════════════════
    CARD TEMPLATE
    Pure function — takes a product object, returns an HTML string.
    Accessible: uses <article>, role="img" aria-label on image area,
    meaningful alt text on <img>.
══════════════════════════════════════════════════════════════════ */
function productCardHTML(p, index) {
  const specBadges = (p.specs || [])
    .map(s => `<span class="inline-block bg-gray-100 text-gray-500 text-[11px] font-medium px-2 py-0.5 rounded-full">${escapeHtml(s)}</span>`)
    .join("");

  const trendingBadge = p.trending
    ? `<span class="absolute top-3 left-3 z-10 bg-indigo-500 text-white text-[10px] font-bold uppercase tracking-wide px-2.5 py-1 rounded-full">
        Trending
      </span>`
    : "";

  const labelBadge = p.badge
    ? `<span class="absolute top-3 right-3 z-10 bg-white/90 backdrop-blur-sm text-gray-700 text-[10px] font-bold uppercase tracking-wide px-2.5 py-1 rounded-full shadow-sm border border-gray-100">
        ${escapeHtml(p.badge)}
        </span>`
    : "";

  // Everything below that came from the database (name, brand, type, description, specs, badge, image) is
  // escaped: an admin can type anything there, and it must show as text, never run as markup.
  const isFav = Favorites.isFavorited(p.id);
  const id = Number(p.id);
  const nameAttr = escapeAttr(p.name);
  const image = safeImageUrl(p.image);
  // The product's own page (the server writes its address into every product). A card without one is not a link.
  const pageUrl = safeImageUrl(p.url);

  // A product with no picture (one added in the admin without an image) shows a neutral placeholder with its
  // brand name, and a picture that fails to load is swapped for the same placeholder (see productPlaceholderHTML).
  const picture = image
    ? `<img
          src="${escapeAttr(image)}"
          alt="${escapeAttr(p.imageAlt || p.name)}"
          loading="lazy"
          class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-500"
          onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
        />
        ${productPlaceholderHTML(p, { hidden: true })}`
    : productPlaceholderHTML(p);

  return `
    <article
      class="product-card glass-panel dark:bg-neutral-800 dark:border-none group bg-white/70 backdrop-blur-md rounded-2xl border border-gray-100 shadow-sm overflow-hidden hover:shadow-md hover:-translate-y-1 transition-all duration-200 flex flex-col"
      style="animation-delay:${index * 40}ms"
      aria-label="${nameAttr} by ${escapeAttr(p.brand)}"
    >
      <!-- ── Image ── -->
      <div class="relative bg-gradient-to-br from-gray-50 to-gray-100 h-48 overflow-hidden flex-shrink-0">
        ${trendingBadge}
        ${labelBadge}
        ${picture}
        ${pageUrl ? `<a href="${escapeAttr(pageUrl)}" class="absolute inset-0 z-[5]" tabindex="-1" aria-hidden="true"></a>` : ""}
      </div>

      <!-- ── Info ── -->
      <div class="p-4 flex flex-col flex-1">
        <!-- Brand · Type -->
        <div class="text-[10px] font-semibold uppercase tracking-widest text-indigo-400 mb-0.5">
          ${escapeHtml(p.brand)}${p.type ? ` · ${escapeHtml(p.type)}` : ""}
        </div>

        <!-- Name -->
        <h3 class=" dark:text-white font-bold text-gray-900 text-md leading-snug mb-1.5 ">
          ${pageUrl ? `<a href="${escapeAttr(pageUrl)}" class="hover:text-indigo-500 focus:outline-none focus-visible:underline transition-colors">${escapeHtml(p.name)}</a>` : escapeHtml(p.name)}
        </h3>

        <!-- Description -->
        <p class=" dark:text-white text-gray-400 text-sm leading-relaxed mb-2.5 line-clamp-2 flex-1">
          ${escapeHtml(p.desc || "")}
        </p>

        <!-- Spec badges -->
        <div class="flex flex-wrap gap-1 mb-4 mt-3" aria-label="Key specifications">
          ${specBadges}
        </div>

        <!-- Price + CTA -->
        <div class="flex flex-wrap items-center justify-between gap-2 mt-auto">
          <span class="font-bold text-gray-900 dark:text-white text-base" aria-label="Price: $${p.price}">
            $${p.price.toLocaleString()}
          </span>
          <div class="flex items-center gap-2">
            <button onclick="handleFavoriteToggle(this, ${id})" data-fav-btn
              aria-label="${isFav ? `Remove ${nameAttr} from favorites` : `Save ${nameAttr} to favorites`}"
              aria-pressed="${isFav ? 'true' : 'false'}"
              class="glass-icon-btn p-2 rounded-full border border-gray-200 dark:border-gray-700 transition-colors ${isFav ? 'text-red-500' : 'text-gray-400 hover:text-red-400'}">
              <svg class="w-4 h-4" fill="${isFav ? 'currentColor' : 'none'}" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/>
              </svg>
            </button>
            <button onclick="addToCart(${id})" aria-label="Add ${nameAttr} to cart" class="bg-gray-900 hover:bg-indigo-500 dark:hover:bg-indigo-500 dark:bg-neutral-900 focus:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-1 text-white text-xs font-semibold whitespace-nowrap px-4 py-2 rounded-full transition-colors duration-200 active:scale-95" >
              Add to cart
            </button>
          </div>
        </div>
      </div>
    </article>`;
}

/* The card's "Add to cart" button only carries the product's number; the product itself is looked up
   here, so no product text is ever written into an onclick attribute. */
function addToCart(id) {
  const product = PRODUCTS.find(p => Number(p.id) === id);
  if (product) Cart.add(product);
}

/* ══════════════════════════════════════════════════════════════════
    FAVORITE TOGGLE
    On the shop page, just flips the heart icon in place. On the
    favorites page, an un-favorite also removes the card from view.
══════════════════════════════════════════════════════════════════ */
async function handleFavoriteToggle(btn, productId) {
  btn.disabled = true;
  const result = await Favorites.toggle(productId);
  btn.disabled = false;
  if (!result || !result.ok) return;

  const isFav = result.favorited;
  setHeartState(btn, isFav);

  if (!isFav && window.location.pathname === '/favorites') {
    const card = btn.closest('article');
    if (card) card.remove();
    const grid = document.getElementById('product-grid');
    const remaining = grid ? grid.querySelectorAll('article').length : 0;
    const countEl = document.getElementById('product-count');
    if (countEl) countEl.textContent = `${remaining} product${remaining !== 1 ? 's' : ''}`;
    if (remaining === 0 && grid) {
      grid.innerHTML = `
        <div class="col-span-full flex flex-col items-center justify-center py-20 text-center">
          <div class="text-5xl mb-4" aria-hidden="true">🤍</div>
          <h3 class="text-gray-700 dark:text-gray-200 font-semibold text-lg mb-1">No favorites yet</h3>
          <p class="text-gray-400 text-sm mb-4">Tap the heart on any product to save it here.</p>
          <a href="/shop" class="text-indigo-500 text-sm font-medium hover:underline">Browse the shop</a>
        </div>`;
    }
  }
}

/* ══════════════════════════════════════════════════════════════════
    RENDER PRODUCTS
══════════════════════════════════════════════════════════════════ */
function renderProducts(list) {
  const grid  = document.getElementById("product-grid");
  const count = document.getElementById("product-count");
  if (!grid) return;

  count && (count.textContent = `${list.length} product${list.length !== 1 ? "s" : ""}`);

  if (list.length === 0) {
    grid.innerHTML = `
      <div class="col-span-full flex flex-col items-center justify-center py-20 text-center" role="status">
        <div class="text-5xl mb-4" aria-hidden="true">🔍</div>
        <h3 class="text-gray-700 font-semibold text-lg mb-1">No products found</h3>
        <p class="text-gray-400 text-sm">Try a different brand, category, or search term.</p>
        <button onclick="clearAll()" class="mt-4 text-indigo-500 text-sm font-medium hover:underline focus:underline focus:outline-none">
          Clear all filters
        </button>
      </div>`;
    return;
  }

  grid.innerHTML = list.map((p, i) => productCardHTML(p, i)).join("");
}

/* ══════════════════════════════════════════════════════════════════
    FILTER & SORT PIPELINE
══════════════════════════════════════════════════════════════════ */
function applyFilters(searchQuery = "") {
  const q = searchQuery.toLowerCase().trim();

  let base = [...PRODUCTS];

  // 1. Category
  if (activeCategory !== "all") {
    base = base.filter(p => p.category === activeCategory);
  }

  // 2. Brand
  if (activeBrand !== "all") {
    base = base.filter(p => p.brand.toLowerCase() === activeBrand);
  }

  // 3. Trending toggle
  if (activeStatus === "trending") {
    base = base.filter(p => p.trending);
  }

  // 4. Price range
  if (activePriceRange !== "all") {
    base = base.filter(p => {
      if (activePriceRange === "under500")  return p.price < 500;
      if (activePriceRange === "500to1000") return p.price >= 500 && p.price <= 1000;
      if (activePriceRange === "above1000") return p.price > 1000;
      return true;
    });
  }

  // 5. Free-text search across name, brand, type, category, desc, specs. A product added in the admin has no
  // type, description or specs (they come as null), so a missing value is read as an empty one.
  if (q) {
    const has = value => String(value ?? "").toLowerCase().includes(q);
    base = base.filter(p =>
      has(p.name) || has(p.brand) || has(p.type) || has(p.category) || has(p.desc) ||
      (p.specs || []).some(spec => has(spec))
    );
  }

  // 6. Sort
  base = sortList(base, currentSort);

  filteredList = base;
  renderProducts(filteredList);
}

function sortList(list, method) {
  const arr = [...list];
  if (method === "price-asc")  return arr.sort((a, b) => a.price - b.price);
  if (method === "price-desc") return arr.sort((a, b) => b.price - a.price);
  if (method === "name")       return arr.sort((a, b) => a.name.localeCompare(b.name));
  return arr; // "default" / featured order
}

/* ══════════════════════════════════════════════════════════════════
    PRICE FILTER
    Sets state and routes through applyFilters() so it composes with
    category, brand, trending, search, and sort — instead of
    rendering its own isolated result set.
══════════════════════════════════════════════════════════════════ */
function setPriceRange(range) {
  // Toggle off if already active
  activePriceRange = activePriceRange === range ? "all" : range;

  document.querySelectorAll(".price-pill").forEach(btn => {
    const active = btn.dataset.price === activePriceRange;
    btn.classList.toggle("bg-gray-900",     active);
    btn.classList.toggle("text-white",      active);
    btn.classList.toggle("hover:bg-",      active);
    btn.classList.toggle("border-gray-900", active);
    btn.classList.toggle("bg-white/50",    !active);
    btn.classList.toggle("text-gray-600",  !active);
    btn.classList.toggle("dark:text-gray-300", !active);
    btn.classList.toggle("border-white/60",!active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
  });

  applyFilters(document.getElementById("search-input")?.value || "");
}

/* ── Exposed sort function (called by the <select> in HTML) ── */
function sortProducts(method) {
  currentSort = method;
  applyFilters(document.getElementById("search-input")?.value || "");
}

/* ══════════════════════════════════════════════════════════════════
    CATEGORY FILTER
    Drives the category-strip tabs AND the filter state.
══════════════════════════════════════════════════════════════════ */
function setCategory(slug) {
  activeCategory = slug;

  // Update category tab UI
  document.querySelectorAll(".cat-tab").forEach(btn => {
    const active = btn.dataset.category === slug;
    btn.classList.toggle("bg-gray-900",     active);
    btn.classList.toggle("text-white",      active);
    btn.classList.toggle("bg-white/50",    !active);
    btn.classList.toggle("text-gray-600",  !active);
    btn.classList.toggle("dark:text-gray-300", !active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
  });

  // Reset brand when category changes
  activeBrand = "all";
  document.querySelectorAll(".brand-pill").forEach(btn => {
    setBrandPillState(btn, btn.dataset.brand === "all");
  });

  applyFilters(document.getElementById("search-input")?.value || "");
}

/* ══════════════════════════════════════════════════════════════════
    BRAND FILTER
══════════════════════════════════════════════════════════════════ */
function setBrand(brandId) {
  // Toggle off if already active
  activeBrand = activeBrand === brandId ? "all" : brandId;

  document.querySelectorAll(".brand-pill").forEach(btn => {
    const active = btn.dataset.brand === activeBrand;
    setBrandPillState(btn, active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
  });

  applyFilters(document.getElementById("search-input")?.value || "");
}

function setBrandPillState(btn, active) {
  btn.classList.toggle("bg-indigo-500",   active);
  btn.classList.toggle("text-white",      active);
  btn.classList.toggle("bg-white/50",    !active);
  btn.classList.toggle("text-gray-600",  !active);
  btn.classList.toggle("dark:text-gray-300", !active);
}

/* ══════════════════════════════════════════════════════════════════
    TRENDING TOGGLE (filter-pill with data-filter="trending")
══════════════════════════════════════════════════════════════════ */
function setFilter(filterVal) {
  activeStatus = activeStatus === filterVal ? "all" : filterVal;

  document.querySelectorAll(".filter-pill").forEach(btn => {
    const active = btn.dataset.filter === activeStatus;
    btn.classList.toggle("bg-gray-900",   active);
    btn.classList.toggle("text-white",    active);
    btn.classList.toggle("bg-white/50",  !active);
    btn.classList.toggle("text-gray-600",!active);
    btn.classList.toggle("dark:text-gray-300", !active);
    btn.classList.toggle("border",       !active);
    btn.classList.toggle("border-white/60", !active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
  });

  applyFilters(document.getElementById("search-input")?.value || "");
}

/* ══════════════════════════════════════════════════════════════════
    CLEAR ALL
══════════════════════════════════════════════════════════════════ */
function clearAll() {
  activeCategory   = "all";
  activeBrand      = "all";
  activeStatus     = "all";
  activePriceRange = "all";
  currentSort      = "default";

  const input = document.getElementById("search-input");
  if (input) input.value = "";

  document.querySelectorAll(".cat-tab").forEach(btn => {
    const isAll = btn.dataset.category === "all";
    btn.classList.toggle("bg-gray-900",     isAll);
    btn.classList.toggle("text-white",      isAll);
    btn.classList.toggle("bg-white/50",    !isAll);
    btn.classList.toggle("text-gray-600",  !isAll);
    btn.classList.toggle("dark:text-gray-300", !isAll);
  });

  // The "All brands" pill (category pages only) is the selected one once brand is reset
  document.querySelectorAll(".brand-pill").forEach(b => {
    const isAll = b.dataset.brand === "all";
    setBrandPillState(b, isAll);
    b.setAttribute("aria-pressed", isAll ? "true" : "false");
  });
  document.querySelectorAll(".filter-pill").forEach(b => {
    b.classList.remove("bg-gray-900","text-white");
    b.classList.add("bg-white/50","text-gray-600","dark:text-gray-300","border","border-white/60");
  });
  document.querySelectorAll(".price-pill").forEach(b => {
    b.classList.remove("bg-gray-900","text-white","border-gray-900");
    b.classList.add("bg-white/50","text-gray-600","dark:text-gray-300","border-white/60");
    b.setAttribute("aria-pressed", "false");
  });

  const sortEl = document.getElementById("sort-select");
  if (sortEl) sortEl.value = "default";

  const priceEl = document.getElementById("price-select");
  if (priceEl) priceEl.value = "all";

  applyFilters("");
}

function clearSearch() {
  const input = document.getElementById("search-input");
  if (input) input.value = "";
  applyFilters("");
}

/* ══════════════════════════════════════════════════════════════════
    DYNAMIC PILL BUILDER
    Reads CATEGORIES and BRANDS from products-data.js and
    injects the HTML into #category-tabs and #brand-pills.
══════════════════════════════════════════════════════════════════ */
/* Floating glass pill markup shared by the category/brand rows — glides
   behind whichever pill is hovered, same behaviour as the nav links. */
function hoverPillSpanHTML(id) {
  return `<span id="${id}" class="nav-hover-pill absolute rounded-full opacity-0 pointer-events-none"
    style="transition: left 0.35s cubic-bezier(0.34,1.56,0.64,1), top 0.35s cubic-bezier(0.34,1.56,0.64,1), width 0.35s cubic-bezier(0.34,1.56,0.64,1), height 0.35s cubic-bezier(0.34,1.56,0.64,1), opacity 0.2s ease;"></span>`;
}

function buildFilterUI() {
  // ── Category tabs ──────────────────────────────────────────────
  const catContainer = document.getElementById("category-tabs");
  const onCategoryPage = typeof SHOP_CATEGORY !== "undefined" && SHOP_CATEGORY;

  // No #category-tabs on a /shop/{category} page (the view omits it), so this is skipped there.
  if (catContainer) {
    const allTab = `
      <button
        data-category="all"
        onclick="setCategory('all')"
        aria-pressed="true"
        class="cat-tab glass-chip relative z-10 text-sm font-bold px-4 py-2 rounded-full transition-all duration-200 bg-gray-900 text-white whitespace-nowrap" >All Products</button>`;
    // render cat button
    const catTabs = CATEGORIES.map(c => `
      <button
        data-category="${escapeAttr(c.slug)}"
        onclick="setCategory(this.dataset.category)"
        aria-pressed="false"
        class="cat-tab glass-chip relative z-10 text-sm font-bold px-4 py-2 rounded-full backdrop-blur-md transition-all duration-200 bg-white/50 text-gray-600 dark:text-gray-300 whitespace-nowrap flex items-center gap-1.5"
      >
        <span aria-hidden="true">${escapeHtml(c.icon)}</span>${escapeHtml(c.label)}
      </button>`).join("");

    catContainer.innerHTML = hoverPillSpanHTML("cat-hover-pill") + allTab + catTabs;
    bindHoverPill(catContainer, document.getElementById("cat-hover-pill"), ".cat-tab");
  }

  // ── Brand pills ────────────────────────────────────────────────
  const brandContainer = document.getElementById("brand-pills");
  if (brandContainer) {
    // A brand with a logo shows it as a small round picture before its name (decorative: the name is
    // the label). The address was built by the server from a file name it generated itself.
    const brandLogo = b => safeImageUrl(b.logo)
      ? `<img src="${escapeAttr(safeImageUrl(b.logo))}" alt="" loading="lazy" class="w-5 h-5 rounded-full object-cover shrink-0">`
      : "";
    const brandPills = BRANDS.map(b => `
      <button
        data-brand="${escapeAttr(b.id)}"
        onclick="setBrand(this.dataset.brand)"
        aria-pressed="false"
        class="brand-pill glass-chip relative z-10 text-sm font-bold px-4 py-2 rounded-full backdrop-blur-md transition-all duration-200 bg-white/50 text-gray-600 dark:text-gray-300 whitespace-nowrap${b.logo ? " inline-flex items-center gap-2" : ""}"
      >${brandLogo(b)}${escapeHtml(b.label)}</button>`).join("");

    // On a category page the brand row is the main way to narrow the list, so give it an
    // explicit "All brands" reset (setBrand('all') clears the brand filter).
    const allBrandsPill = onCategoryPage ? `
      <button
        data-brand="all"
        onclick="setBrand('all')"
        aria-pressed="true"
        class="brand-pill glass-chip relative z-10 text-sm font-bold px-4 py-2 rounded-full backdrop-blur-md transition-all duration-200 bg-indigo-500 text-white whitespace-nowrap"
      >All brands</button>` : "";

    brandContainer.innerHTML = hoverPillSpanHTML("brand-hover-pill") + allBrandsPill + brandPills;
    bindHoverPill(brandContainer, document.getElementById("brand-hover-pill"), ".brand-pill");
  }
}

/* ══════════════════════════════════════════════════════════════════
    INIT
══════════════════════════════════════════════════════════════════ */
document.addEventListener("DOMContentLoaded", () => {
  buildFilterUI();

  const searchInput = document.getElementById("search-input");
  if (searchInput) {
    searchInput.addEventListener("input", e => applyFilters(e.target.value));
  }

  // Show all products on load (not trending-only, so everything is visible)
  applyFilters("");
});
