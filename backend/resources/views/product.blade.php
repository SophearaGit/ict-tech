@extends('layouts.app')

@section('title', $product->name . ' — ' . config('shop.store.name'))

@section('head')
  <meta name="description" content="{{ $metaDescription }}">
  <link rel="canonical" href="{{ route('product', $product) }}">
  <meta property="og:site_name" content="{{ config('shop.store.name') }}">
  <meta property="og:type" content="product">
  <meta property="og:title" content="{{ $product->name }}">
  <meta property="og:description" content="{{ $metaDescription }}">
  <meta property="og:url" content="{{ route('product', $product) }}">
  @if ($metaImage)
    <meta property="og:image" content="{{ $metaImage }}">
  @endif
  <meta name="twitter:card" content="{{ $metaImage ? 'summary_large_image' : 'summary' }}">
  <script type="application/ld+json">{!! $structuredData !!}</script>
@endsection

@section('content')
@php
  // Whole dollars are shown without cents ($1,199), anything else with them ($449.50), like the product cards.
  $price = (float) $product->price;
  $priceText = '$' . number_format($price, fmod($price, 1) == 0.0 ? 0 : 2);
  $stockText = ['in' => 'In stock', 'low' => 'Only ' . $product->qty . ' left', 'out' => 'Out of stock'][$stock];
  $stockDot = ['in' => 'bg-green-500', 'low' => 'bg-amber-500', 'out' => 'bg-red-500'][$stock];
  $specs = array_filter((array) $product->specs, 'is_scalar');
@endphp
<div class="pt-20">
  <main class="max-w-7xl mx-auto px-4 sm:px-5 pt-6 pb-16" aria-label="Product details">

    <!-- BREADCRUMB -->
    <nav aria-label="Breadcrumb" class="mb-5 sm:mb-8 text-sm text-gray-400 dark:text-gray-400">
      <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <li><a href="{{ route('shop') }}" class="hover:text-indigo-500 transition-colors">Shop</a></li>
        @if ($category)
          <li aria-hidden="true">›</li>
          <li><a href="{{ route('shop.category', $category['slug']) }}" class="hover:text-indigo-500 transition-colors">{{ $category['label'] }}</a></li>
        @endif
        <li aria-hidden="true">›</li>
        <li aria-current="page" class="text-gray-700 dark:text-gray-200">{{ $product->name }}</li>
      </ol>
    </nav>

    <article class="grid gap-8 lg:grid-cols-2 lg:gap-14 items-start">

      <!-- PICTURE -->
      <div class="relative aspect-square sm:aspect-[4/3] lg:aspect-square rounded-3xl overflow-hidden bg-gradient-to-br from-gray-50 to-gray-100 dark:from-neutral-800 dark:to-neutral-700 border border-gray-100 dark:border-none shadow-sm">
        @include('partials.product-picture', [
          'image' => $image,
          'alt' => $product->image_alt ?: $product->name,
          'brand' => $product->brand->name,
          'large' => true,
        ])
        @if ($product->trending)
          <span class="absolute top-4 left-4 z-10 bg-indigo-500 text-white text-[11px] font-bold uppercase tracking-wide px-3 py-1.5 rounded-full">Trending</span>
        @endif
        @if ($product->badge)
          <span class="absolute top-4 right-4 z-10 bg-white/90 backdrop-blur-sm text-gray-700 text-[11px] font-bold uppercase tracking-wide px-3 py-1.5 rounded-full shadow-sm border border-gray-100">{{ $product->badge }}</span>
        @endif
      </div>

      <!-- DETAILS -->
      <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-indigo-400">{{ $product->brand->name }}@if ($product->type) · {{ $product->type }}@endif</p>
        <h1 class="mt-2 font-bold text-3xl sm:text-4xl text-gray-900 dark:text-white leading-tight">{{ $product->name }}</h1>

        <p id="product-price" class="mt-5 font-bold text-3xl text-gray-900 dark:text-white">{{ $priceText }}</p>
        <p id="stock-status" data-stock="{{ $stock }}" class="mt-2 inline-flex items-center gap-2 text-sm font-medium text-gray-600 dark:text-gray-300">
          <span class="w-2 h-2 rounded-full {{ $stockDot }}" aria-hidden="true"></span>{{ $stockText }}
        </p>

        @if (trim((string) $product->description) !== '')
          <p class="mt-6 text-gray-600 dark:text-gray-300 leading-relaxed">{{ $product->description }}</p>
        @endif

        @if ($specs)
          <ul class="mt-5 flex flex-wrap gap-2" aria-label="Key specifications">
            @foreach ($specs as $spec)
              <li class="inline-block bg-gray-100 dark:bg-neutral-700 text-gray-600 dark:text-gray-200 text-xs font-medium px-3 py-1 rounded-full">{{ $spec }}</li>
            @endforeach
          </ul>
        @endif

        <!-- BUY BOX (the home page's "Buy" buttons link here with #buy) -->
        <div id="buy" class="mt-8 flex items-center gap-3 scroll-mt-28">
          @if ($stock === 'out')
            <button type="button" id="add-to-cart-btn" disabled class="flex-1 sm:flex-none sm:min-w-[14rem] bg-gray-200 dark:bg-neutral-700 text-gray-500 dark:text-gray-400 font-semibold px-8 py-3.5 rounded-2xl text-sm cursor-not-allowed">Out of stock</button>
          @else
            <button type="button" id="add-to-cart-btn" onclick="addProductToCart()" class="flex-1 sm:flex-none sm:min-w-[14rem] bg-gray-900 hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2 text-white font-semibold px-8 py-3.5 rounded-2xl text-sm transition-colors active:scale-95">Add to cart</button>
          @endif
          <button type="button" id="favorite-btn" onclick="toggleProductFavorite(this)"
            aria-pressed="{{ $favorited ? 'true' : 'false' }}" aria-label="Save {{ $product->name }} to favorites"
            class="glass-icon-btn p-3.5 rounded-full border border-gray-200 dark:border-gray-700 transition-colors {{ $favorited ? 'text-red-500' : 'text-gray-400 hover:text-red-400' }}">
            <svg class="w-5 h-5" fill="{{ $favorited ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/>
            </svg>
          </button>
        </div>
      </div>
    </article>

    <!-- RELATED PRODUCTS -->
    @if ($related->isNotEmpty())
      <section aria-label="Related products" class="mt-16">
        <h2 class="font-bold text-xl text-gray-900 dark:text-white mb-5">You may also like</h2>
        <div class="grid grid-cols-1 min-[520px]:grid-cols-2 lg:grid-cols-4 gap-5">
          @foreach ($related as $other)
            @php
              $otherPrice = (float) $other->price;
            @endphp
            <a data-related-product href="{{ route('product', $other) }}"
              class="group block bg-white/70 dark:bg-neutral-800 backdrop-blur-md rounded-2xl border border-gray-100 dark:border-none shadow-sm overflow-hidden hover:shadow-md hover:-translate-y-1 transition-all duration-200">
              <div class="relative h-44 overflow-hidden bg-gradient-to-br from-gray-50 to-gray-100 dark:from-neutral-700 dark:to-neutral-800">
                @include('partials.product-picture', [
                  'image' => \App\Support\StorefrontProduct::imageUrl($other->image),
                  'alt' => $other->image_alt ?: $other->name,
                  'brand' => $other->brand->name,
                  'lazy' => true,
                ])
              </div>
              <div class="p-4">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-indigo-400">{{ $other->brand->name }}</p>
                <p class="mt-0.5 font-bold text-gray-900 dark:text-white leading-snug">{{ $other->name }}</p>
                <p class="mt-1 font-semibold text-gray-700 dark:text-gray-200">${{ number_format($otherPrice, fmod($otherPrice, 1) == 0.0 ? 0 : 2) }}</p>
              </div>
            </a>
          @endforeach
        </div>
      </section>
    @endif
  </main>
</div>

@include('partials.footer')
@endsection

@section('pre-scripts')
<script>
  window.__FAVORITE_IDS__ = {{ \Illuminate\Support\Js::from($favorited ? [$product->id] : []) }};
</script>
@endsection

@section('extra-scripts')
<script>
  // The same product data the shop cards use (StorefrontProduct): what the cart stores and shows.
  const PRODUCT = {{ \Illuminate\Support\Js::from($cartProduct) }};

  function addProductToCart() {
    Cart.add(PRODUCT);
  }

  async function toggleProductFavorite(btn) {
    btn.disabled = true;
    const result = await Favorites.toggle(PRODUCT.id);
    btn.disabled = false;
    if (result && result.ok) setHeartState(btn, result.favorited);
  }
</script>
@endsection
