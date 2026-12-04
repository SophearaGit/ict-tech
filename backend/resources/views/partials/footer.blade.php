{{-- The footer every shop page shares, so the name, the year and the links cannot differ from page to page.
     The year is the current one; the name comes from config('shop.store'). --}}
<footer class="bg-black py-8">
  <div class="max-w-7xl mx-auto px-5 flex flex-col sm:flex-row items-center justify-between gap-4 text-base text-gray-400">
    <span class="font-display font-bold text-white">ICT<span class="text-indigo-500">Tech</span></span>
    <span>© {{ now()->year }} {{ config('shop.store.name') }}. All rights reserved.</span>
    <nav aria-label="Footer links" class="flex gap-5">
      <a href="{{ route('shop') }}" class="text-gray-300 hover:text-white transition-colors">Shop</a>
      <a href="{{ route('contact') }}" class="text-gray-300 hover:text-white transition-colors">Contact</a>
      <a href="{{ route('privacy') }}" class="text-gray-300 hover:text-white transition-colors">Privacy</a>
    </nav>
  </div>
</footer>
