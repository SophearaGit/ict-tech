@extends('layouts.app')

@section('title', ($category ? $category['label'] : 'Shop Tech') . ' — ' . config('shop.store.name'))

@section('content')
<div class="pt-20">
  <!-- PAGE HEADER: the title, the search and the filters. Kept short so the products start near the top of the screen. -->
  <div class="max-w-7xl mx-auto px-5 pt-8 sm:pt-10 pb-2">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div>
        @if ($category)
          {{-- A category page says where you are, with a way back to the whole shop. --}}
          <nav aria-label="Breadcrumb" class="mb-2 text-sm text-gray-400">
            <ol class="flex items-center gap-2">
              <li><a href="{{ route('shop') }}" class="hover:text-indigo-500 transition-colors">Shop</a></li>
              <li aria-hidden="true">›</li>
              <li aria-current="page" class="text-gray-700 dark:text-gray-200">{{ $category['label'] }}</li>
            </ol>
          </nav>
          <h1 class="font-bold text-3xl sm:text-4xl text-gray-900 dark:text-gray-100">{{ $category['label'] }}</h1>
        @else
          <h1 class="font-bold text-3xl sm:text-4xl text-gray-900 dark:text-gray-100">Shop Tech</h1>
          <p class="mt-1 text-gray-400 dark:text-gray-300">The best brands, curated.</p>
        @endif
      </div>

      <!-- Search bar -->
      <div class="relative w-full sm:w-80" role="search">
        <label for="search-input" class="sr-only">Search products by name, brand, or type</label>
        <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
            fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input
          id="search-input"
          type="search"
          placeholder="Search brand, name, spec…"
          autocomplete="off"
          class="glass-input w-full pl-10 pr-10 py-3 bg-white/80 backdrop-blur-md border border-gray-200 rounded-2xl text-sm text-gray-800 placeholder-gray-400 transition-all"
        />
        <button
          onclick="clearSearch()"
          title="Clear search"
          aria-label="Clear search"
          class="absolute right-3.5 top-1/2 -translate-y-1/2 text-gray-300 hover:text-gray-600 transition-colors"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
          </svg>
        </button>
      </div>
    </div>

    <!-- FILTERS: each label sits beside its row from 768 px up, and above it on a phone. The rows scroll sideways on a
         phone and wrap on a wider screen (see .pill-scroll in the layout). -->
    <div class="mt-5 space-y-3">
      <!-- CATEGORY TABS (full shop only — a category page is already scoped, brands only) -->
      @unless ($category)
      <div class="md:flex md:items-center md:gap-4">
        <p class="text-[12px] font-semibold uppercase tracking-widest text-gray-400 dark:text-white mb-2 md:mb-0 md:w-20 md:shrink-0">Category</p>
        <div id="category-tabs"
          class="pill-scroll -mx-5 px-5 sm:mx-0 sm:px-0 flex gap-2 pb-1 relative md:min-w-0 md:flex-1"
          role="group"
          aria-label="Filter by category"
        ></div>
      </div>
      @endunless

      <!-- BRAND PILLS, with the Trending and Reset controls -->
      <div class="md:flex md:items-center md:gap-4">
        <p class="text-[12px] font-semibold uppercase tracking-widest text-gray-400 dark:text-white mb-2 md:mb-0 md:w-20 md:shrink-0">Brand</p>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:gap-6 md:min-w-0 md:flex-1">
          <div
            id="brand-pills"
            class="pill-scroll -mx-5 px-5 sm:mx-0 sm:px-0 flex gap-2 pb-1 relative lg:min-w-0"
            role="group"
            aria-label="Filter by brand"
          ></div>

          <!-- TRENDING TOGGLE -->
          <div class="flex items-center gap-2 flex-shrink-0">
            <button
              data-filter="trending"
              onclick="setFilter('trending')"
              aria-pressed="false"
              class="filter-pill glass-chip text-xs font-semibold px-4 py-2 rounded-full border backdrop-blur-md transition-all duration-200 bg-white/50 text-gray-600 dark:text-gray-300 border-white/60"
            >
              🔥 Trending only
            </button>
            <button
              onclick="clearAll()"
              class="text-sm text-gray-400 hover:text-indigo-500 transition-colors px-2 py-2 focus:outline-none focus:underline"
              aria-label="Clear all filters and search"
            >
              Reset all
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- PRODUCT GRID -->
  <main id="main-content" class="max-w-7xl mx-auto px-5 pt-3 pb-20" aria-label="Product listing">
    <!-- Results bar -->
    <div class="flex flex-wrap items-center justify-between mb-4 gap-3">
      <p id="product-count" class="text-md text-gray-400 font-medium w-full sm:w-auto" role="status" aria-live="polite" aria-atomic="true"></p>
      <div class="flex items-center gap-3 w-full sm:w-auto">
          <div class="flex items-center gap-2 min-w-0 flex-1 sm:flex-none">
            <label for="sort-select" class="text-sm text-gray-400 whitespace-nowrap">Sort:</label>
            <select
              id="sort-select"
              onchange="sortProducts(this.value)"
              class="min-w-0 flex-1 sm:flex-none text-sm bg-white/80 border border-gray-200 rounded-xl px-3 py-1.5 text-gray-700 outline-none cursor-pointer focus:ring-2 focus:ring-indigo-300"
            >
              <option value="default">Featured</option>
              <option value="price-asc">Price: Low to High</option>
              <option value="price-desc">Price: High to Low</option>
              <option value="name">Name A–Z</option>
            </select>
          </div>
          <div class="flex items-center gap-2 min-w-0 flex-1 sm:flex-none">
            <label for="price-select" class="text-sm text-gray-400 whitespace-nowrap">Price:</label>
            <select
              id="price-select"
              onchange="setPriceRange(this.value)"
              class="min-w-0 flex-1 sm:flex-none text-sm bg-white/80 border border-gray-200 rounded-xl px-3 py-1.5 text-gray-700 outline-none cursor-pointer focus:ring-2 focus:ring-indigo-300"
            >
              <option value="all">All Prices</option>
              <option value="under500">Under $500</option>
              <option value="500to1000">$500 – $1000</option>
              <option value="above1000">Above $1000</option>
            </select>
          </div>
      </div>
    </div>

    <!-- Grid -->
    <div id="product-grid" class="grid grid-cols-1 min-[520px]:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5" aria-label="Products"></div>
  </main>
</div>

@include('partials.footer')
@endsection

@section('pre-scripts')
<script>
  window.__FAVORITE_IDS__ = {{ \Illuminate\Support\Js::from($favoriteIds) }};
</script>
@endsection

@section('extra-scripts')
@php
  $shopCategory = $category ? ['slug' => $category['slug']] : null;
@endphp
<script>
  const PRODUCTS = {{ \Illuminate\Support\Js::from($products) }};
  const CATEGORIES = [
    @foreach ($categories as $cat)
    { slug: {{ \Illuminate\Support\Js::from($cat['slug']) }}, label: {{ \Illuminate\Support\Js::from($cat['label']) }}, icon: {{ \Illuminate\Support\Js::from($cat['icon']) }}, desc: {{ \Illuminate\Support\Js::from($cat['desc']) }} },
    @endforeach
  ];
  // Set on /shop/{category}: shop.js adds an "All brands" pill to the brand row.
  // null on the full /shop page.
  const SHOP_CATEGORY = {{ \Illuminate\Support\Js::from($shopCategory) }};
  const BRANDS = {{ \Illuminate\Support\Js::from($brands) }};
</script>
<script src="{{ asset('assets/js/shop.js') }}"></script>
@endsection
