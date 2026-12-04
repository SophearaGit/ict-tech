<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * What search engines and link previews read from a product page: a short description, the picture's full
 * address and the structured product data (price and availability). It all comes from the product row, and
 * the JSON is written so that nothing in it can end the <script> block it sits in.
 */
final class ProductPageMeta
{
    /** The product's description as one plain line of at most about 160 characters, or a generated sentence when it has none. */
    public static function description(Product $product): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $product->description)));

        if ($text === '') {
            $text = "{$product->name} by {$product->brand->name} at ".config('shop.store.name');
        }

        return Str::limit($text, 155);
    }

    /** The picture as a full address (link previews need one), or null when the product has no usable picture. */
    public static function imageUrl(Product $product): ?string
    {
        $image = StorefrontProduct::imageUrl($product->image);

        if ($image === null) {
            return null;
        }

        return str_starts_with($image, '/') ? url($image) : $image;
    }

    /** schema.org "Product" data with the price (US dollars, like the rest of the shop) and whether it is in stock. */
    public static function structuredData(Product $product, ?string $categoryName): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => self::description($product),
            'brand' => ['@type' => 'Brand', 'name' => $product->brand->name],
            'offers' => [
                '@type' => 'Offer',
                'url' => route('product', $product),
                'priceCurrency' => 'USD',
                'price' => number_format((float) $product->price, 2, '.', ''),
                'availability' => $product->qty > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ],
        ];

        if ($categoryName !== null && $categoryName !== '') {
            $data['category'] = $categoryName;
        }

        if (($image = self::imageUrl($product)) !== null) {
            $data['image'] = [$image];
        }

        return $data;
    }

    /** JSON that is safe to print inside <script type="application/ld+json"> (< > & are written as \uXXXX). */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    }
}
