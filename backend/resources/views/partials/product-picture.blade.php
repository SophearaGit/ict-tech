{{-- A product's picture filling its `relative` box, with the neutral placeholder when it has none, or when it
     fails to load (the <img>'s onerror turns on the placeholder that follows it).
       $image  a web or site address that is safe to print (see StorefrontProduct::imageUrl), or null
       $alt    the picture's description
       $brand  the brand's name, for the placeholder
       $lazy   load only when scrolled near (for pictures below the fold)
       $large  the bigger placeholder, for the product page --}}
@if (! empty($image))
  <img src="{{ $image }}" alt="{{ $alt }}"@if ($lazy ?? false) loading="lazy"@endif class="w-full h-full object-cover object-center" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
  @include('partials.product-placeholder', ['brand' => $brand ?? null, 'hidden' => true, 'large' => $large ?? false])
@else
  @include('partials.product-placeholder', ['brand' => $brand ?? null, 'large' => $large ?? false])
@endif
