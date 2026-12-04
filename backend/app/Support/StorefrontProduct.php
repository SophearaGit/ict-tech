<?php

namespace App\Support;

use App\Models\Product;

/**
 * A product as the customer-facing pages and scripts read it: the shop and favorites lists, the cart, and the
 * product page's Add to cart button all use this one shape, so a product looks the same wherever it appears.
 * (It used to be written out separately in each controller.)
 */
final class StorefrontProduct
{
    /** At or below this many in stock, the product page says how many are left; above it just "In stock". */
    public const LOW_STOCK_AT = 5;

    /**
     * The product as an array (the brand relation must be loaded). `image` is only ever a web or site address
     * or null, and `url` is the product's own page as a site path (/product/12).
     */
    public static function from(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'brand' => $product->brand->name,
            'type' => $product->type,
            'category' => $product->category,
            'price' => (float) $product->price,
            'desc' => $product->description,
            'specs' => $product->specs,
            'image' => self::imageUrl($product->image),
            'imageAlt' => $product->image_alt,
            'trending' => (bool) $product->trending,
            'badge' => $product->badge,
            'url' => route('product', $product, false),
        ];
    }

    /**
     * The picture address when it is a plain web address (http or https) or a site path that starts with one
     * slash, otherwise null, so a "javascript:" or "data:" address can never reach an <img src>. The same rule as
     * safeImageUrl() in script.js.
     */
    public static function imageUrl(?string $image): ?string
    {
        $image = trim((string) $image);

        return preg_match('~^(https?://|/(?!/))~i', $image) === 1 ? $image : null;
    }

    /** 'out' (none left), 'low' (a few left) or 'in' (plenty). */
    public static function stock(int $quantity): string
    {
        if ($quantity < 1) {
            return 'out';
        }

        return $quantity <= self::LOW_STOCK_AT ? 'low' : 'in';
    }
}
