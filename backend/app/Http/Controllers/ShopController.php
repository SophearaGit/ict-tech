<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Product;
use App\Support\ProductPageMeta;
use App\Support\ShopCategories;
use App\Support\StorefrontProduct;
use Illuminate\Support\Facades\Auth;

class ShopController extends Controller
{
    public function __construct(private readonly ShopCategories $categories)
    {
    }

    /**
     * All products — the full /shop page with category tabs and brand filter. The brand
     * buttons are the brands that have at least one visible product, so a brand with nothing
     * to show never appears.
     */
    public function index()
    {
        // visible(): products of a switched-off brand or category are not shown, and neither is a brand
        // button whose products are all hidden.
        $products = Product::visible()->with('brand')->orderBy('id')->get()->map(fn (Product $p) => StorefrontProduct::from($p));
        $brands = Brand::active()->whereHas('products', fn ($query) => $query->visible())->get();

        return view('shop', [
            'products' => $products,
            'favoriteIds' => $this->favoriteIds(),
            'category' => null,
            'categories' => $this->categories->shoppable(),
            'brands' => $this->brandPills($brands),
        ]);
    }

    /**
     * One category only (/shop/phones, ...). The brand list is limited to brands that have visible
     * products in that category. An unknown or switched-off code is a plain 404.
     */
    public function category(string $category)
    {
        $row = $this->categories->find($category) ?? abort(404);

        $products = Product::visible()->with('brand')->where('category', $row['slug'])->orderBy('id')->get();
        $brands = Brand::active()
            ->whereHas('products', fn ($query) => $query->visible()->where('category', $row['slug']))
            ->get();

        return view('shop', [
            'products' => $products->map(fn (Product $p) => StorefrontProduct::from($p))->values(),
            'favoriteIds' => $this->favoriteIds(),
            'category' => $row,
            'categories' => $this->categories->shoppable(),
            'brands' => $this->brandPills($brands),
        ]);
    }

    /**
     * One product's own page. Only a product a customer may buy has one (the same rule as the shop list), so a
     * product of a switched-off brand or category is a plain 404, like an unknown number.
     */
    public function show(string $product)
    {
        $item = Product::visible()->with('brand')->findOrFail($product);
        $category = $this->categories->find($item->category); // null for an old category code that is not in the table

        $related = Product::visible()->with('brand')
            ->where('category', $item->category)
            ->whereKeyNot($item->id)
            ->orderBy('id')
            ->limit(4)
            ->get();

        return view('product', [
            'product' => $item,
            'cartProduct' => StorefrontProduct::from($item),
            'image' => StorefrontProduct::imageUrl($item->image),
            'stock' => StorefrontProduct::stock($item->qty),
            'category' => $category,
            'related' => $related,
            'favorited' => collect($this->favoriteIds())->contains($item->id),
            'metaDescription' => ProductPageMeta::description($item),
            'metaImage' => ProductPageMeta::imageUrl($item),
            'structuredData' => ProductPageMeta::json(ProductPageMeta::structuredData($item, $category['label'] ?? null)),
        ]);
    }

    /**
     * The brand filter buttons shop.js builds from `BRANDS`: id is the lowercase name (what
     * shop.js compares against `p.brand.toLowerCase()`), label is the name as written, logo is
     * the picture's address or null. Sorted ignoring case in PHP so MySQL and SQLite order them
     * the same way.
     */
    private function brandPills(iterable $brands): array
    {
        return collect($brands)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Brand $brand) => ['id' => mb_strtolower($brand->name), 'label' => $brand->name, 'logo' => $brand->logo_url])
            ->values()
            ->all();
    }

    private function favoriteIds()
    {
        return Auth::check() ? Auth::user()->favoriteProducts()->pluck('products.id') : [];
    }
}
