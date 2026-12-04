@extends('layouts.app')

@section('title', 'My Favorites — ' . config('shop.store.name'))

@section('content')
<div class="pt-20">
  <!-- PAGE HEADER -->
  <div class="mt-6">
    <div class="max-w-7xl mx-auto px-5 py-10">
      <h1 class="font-bold text-3xl sm:text-5xl text-gray-900 dark:text-gray-100 mb-1">My Favorites</h1>
      <p class="text-gray-400 text-md dark:text-white mt-3">
        Products you've saved — ready when you are.
      </p>
    </div>
  </div>

  <main class="max-w-7xl mx-auto px-5 py-6 pb-20" aria-label="Favorite products">
    @if (! empty($guest))
      <div class="max-w-md mx-auto flex flex-col items-center text-center py-16 px-6 bg-white/70 dark:bg-neutral-800 rounded-3xl border border-gray-100 dark:border-none shadow-sm">
        <div class="text-5xl mb-4" aria-hidden="true">🤍</div>
        <h2 class="text-gray-900 dark:text-white font-bold text-xl mb-2">Sign in to see your favorites</h2>
        <p class="text-gray-400 text-sm mb-6">Favorites are saved to your account, so you can find them again on any device. You'll come straight back here after signing in.</p>
        <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
          <a href="{{ route('account', ['redirect' => '/favorites']) }}" class="bg-gray-900 hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-600 text-white text-sm font-semibold px-6 py-3 rounded-full transition-colors">Sign in or create account</a>
          <a href="{{ route('shop') }}" class="text-sm font-medium text-indigo-500 hover:underline px-6 py-3">Keep browsing</a>
        </div>
      </div>
    @elseif ($products->isEmpty())
      <div class="flex flex-col items-center justify-center py-20 text-center">
        <div class="text-5xl mb-4" aria-hidden="true">🤍</div>
        <h3 class="text-gray-700 dark:text-gray-200 font-semibold text-lg mb-1">No favorites yet</h3>
        <p class="text-gray-400 text-sm mb-4">Tap the heart on any product to save it here.</p>
        <a href="{{ route('shop') }}" class="text-indigo-500 text-sm font-medium hover:underline">Browse the shop</a>
      </div>
    @else
      <p id="product-count" class="text-md text-gray-400 font-medium mb-5" role="status" aria-live="polite" aria-atomic="true"></p>
      <div id="product-grid" class="grid grid-cols-1 min-[520px]:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5" aria-label="Products"></div>
    @endif
  </main>
</div>

@include('partials.footer')
@endsection

@section('pre-scripts')
<script>
  window.__FAVORITE_IDS__ = {{ \Illuminate\Support\Js::from($products->pluck('id')) }};
</script>
@endsection

@section('extra-scripts')
<script>
  const PRODUCTS = {{ \Illuminate\Support\Js::from($products) }};
</script>
<script src="{{ asset('assets/js/shop.js') }}"></script>
@endsection
