<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * A product with no picture, or one whose picture no longer loads (the seeded Unsplash links do die), shows a
 * plain neutral placeholder with the brand name instead of an emoji from its category. The project has no
 * JavaScript test runner, so this checks the scripts' text; the drawing itself was run in Node against the real
 * functions when it was written.
 */
class ProductPlaceholderTest extends TestCase
{
    private function script(string $name): string
    {
        return str_replace("\r\n", "\n", file_get_contents(public_path("assets/js/{$name}.js")));
    }

    public function test_one_shared_placeholder_is_defined(): void
    {
        $script = $this->script('script');

        $this->assertStringContainsString('function productPlaceholderHTML(', $script);
        // The brand and product name come from the database, so they are escaped like everything else there.
        $this->assertMatchesRegularExpression('~function productPlaceholderHTML\(.*?escapeHtml\(~s', $script);
    }

    public function test_the_shop_card_and_the_cart_use_it_and_no_longer_fall_back_to_an_emoji(): void
    {
        $shop = $this->script('shop');
        $cart = $this->script('script');

        $this->assertStringContainsString('productPlaceholderHTML(p', $shop, 'product card');
        $this->assertStringContainsString('productPlaceholderHTML(item', $cart, 'cart row');

        foreach (['shop' => $shop, 'script' => $cart] as $file => $source) {
            $this->assertStringNotContainsString('categoryIconFor', $source, "{$file}.js still draws a category emoji");
            $this->assertStringNotContainsString('📦', $source, "{$file}.js still has the box emoji");
        }
    }

    public function test_a_picture_that_fails_to_load_swaps_in_the_placeholder_that_follows_it(): void
    {
        $shop = $this->script('shop');

        $this->assertStringContainsString('onerror="this.style.display=\'none\'; this.nextElementSibling.style.display=\'flex\';"', $shop);
        $this->assertMatchesRegularExpression('~<img.*?/>\s*\$\{productPlaceholderHTML\(p, \{ hidden: true \}\)\}~s', $shop);
    }
}
