{{-- A neutral stand-in for a product with no picture, or one that failed to load: a soft background, a plain box
     outline and the brand's name (never an emoji). It looks the same as productPlaceholderHTML() in script.js.
     Put it as the last child of a `relative` box.
       $brand   the brand's name (optional)
       $hidden  drawn switched off, for right after an <img> whose onerror turns it on
       $large   the bigger version, for the product page --}}
<div class="product-placeholder absolute inset-0 {{ ($hidden ?? false) ? 'hidden' : 'flex' }} flex-col items-center justify-center gap-3 bg-gradient-to-br from-gray-100 to-gray-200 dark:from-neutral-700 dark:to-neutral-800 text-gray-400 dark:text-neutral-400" aria-hidden="true">
  <svg class="{{ ($large ?? false) ? 'w-20 h-20' : 'w-10 h-10' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4" d="M3 7l9-4 9 4v10l-9 4-9-4V7zm0 0l9 4m0 0l9-4m-9 4v10"/></svg>
  @if (! empty($brand))
    <span class="px-3 text-center text-xs font-semibold uppercase tracking-widest">{{ $brand }}</span>
  @endif
</div>
