<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Where the home page's product tiles ("Learn more", "Buy", "Shop now") lead. A tile says which product it shows
 * and, as a fallback, what kind of product that is:
 *   - the shop sells a product whose name contains it (ignoring capitals): that product's own page;
 *   - otherwise the category page, when the category is switched on;
 *   - otherwise the whole shop.
 * Nothing is saved: add the product in the admin and the tile finds it on the next page load, and a product that is
 * hidden or removed drops back to its category. One query for the products and one for the categories per page.
 */
class PromoLinks
{
    /** @var Collection<int, Product>|null */
    private ?Collection $products = null;

    /** @var list<string>|null */
    private ?array $categorySlugs = null;

    public function __construct(private readonly ShopCategories $categories) {}

    /**
     * @param  string  $productName  part of the product's name, for example "MacBook Pro 14"
     * @param  string|null  $category  the category code to fall back to, for example "laptops"
     * @param  bool  $buy  for a "Buy" button: a product page is opened at its Add to cart box (#buy)
     */
    public function to(string $productName, ?string $category = null, bool $buy = false): string
    {
        $needle = mb_strtolower(trim($productName));

        if ($needle !== '') {
            $product = $this->products()->first(fn (Product $p) => str_contains(mb_strtolower($p->name), $needle));

            if ($product !== null) {
                return route('product', $product).($buy ? '#buy' : '');
            }
        }

        if ($category !== null && in_array($category, $this->categorySlugs(), true)) {
            return route('shop.category', $category);
        }

        return route('shop');
    }

    /** The products a customer may buy, oldest first (only id and name are read). */
    private function products(): Collection
    {
        return $this->products ??= Product::visible()->orderBy('id')->get(['id', 'name']);
    }

    /** @return list<string> the codes of the categories that are switched on */
    private function categorySlugs(): array
    {
        return $this->categorySlugs ??= $this->categories->active()->pluck('slug')->all();
    }
}
