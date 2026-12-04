<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * One page per product (/product/{id}): the picture, the full description and specs, the price, whether it is
 * in stock, and the Add to cart button. The home page's "Learn more" and "Buy" buttons and the shop's product
 * cards open it. Only products a customer may buy (the same rule as the shop) have a page; the rest are a 404.
 */
class ProductPageTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    private function phone(array $overrides = []): Product
    {
        return $this->makeProduct($overrides + [
            'name' => 'Galaxy S24 Ultra',
            'type' => 'Smartphone',
            'category' => 'phones',
            'price' => '1299.00',
            'qty' => 20,
            'description' => '200MP camera, built-in S Pen and a 5000mAh battery.',
            'specs' => ['200MP', 'S Pen', 'Snapdragon 8 Gen 3'],
            'badge' => 'Hot',
            'trending' => true,
            'image' => 'https://images.example.test/s24.jpg',
            'image_alt' => 'The Galaxy S24 Ultra with its pen',
        ]);
    }

    private function page(Product $product)
    {
        return $this->get(route('product', $product))->assertOk();
    }

    /** The first <script type="application/ld+json"> block, decoded. */
    private function structuredData(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m), 'no structured data on the page');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The PRODUCT the page's Add to cart button hands to the cart, decoded. The page writes it with Laravel's
     * Js::from, which hex-escapes < > & and quotes, so the text between the quotes is itself a JSON string.
     */
    private function cartProduct(string $html): array
    {
        $this->assertSame(1, preg_match("/const PRODUCT = JSON\.parse\('(.*?)'\);/s", $html, $m), 'no PRODUCT on the page');

        $json = json_decode('"'.$m[1].'"', false, flags: JSON_THROW_ON_ERROR);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_address_is_product_slash_id(): void
    {
        $product = $this->phone();

        $this->assertSame(url('/product/'.$product->id), route('product', $product));
    }

    public function test_the_page_shows_the_product_in_full(): void
    {
        $product = $this->phone(['brand_id' => $this->makeBrand('Samsung')->id]);

        $this->page($product)
            ->assertSee('Galaxy S24 Ultra')
            ->assertSee('Samsung')
            ->assertSee('Smartphone')
            ->assertSee('200MP camera, built-in S Pen and a 5000mAh battery.')
            ->assertSee('Snapdragon 8 Gen 3')
            ->assertSee('$1,299', false)
            ->assertSee('Hot')
            ->assertSee('https://images.example.test/s24.jpg', false)
            ->assertSee('alt="The Galaxy S24 Ultra with its pen"', false);
    }

    public function test_the_title_names_the_product_and_the_store(): void
    {
        $html = $this->page($this->phone())->getContent();

        $this->assertMatchesRegularExpression('~<title>Galaxy S24 Ultra — ICTTech</title>~', $html);
        $this->assertSame(1, preg_match('~<h1[^>]*>\s*Galaxy S24 Ultra\s*</h1>~', $html), 'the product name is the page heading');
    }

    public function test_the_price_shows_cents_only_when_there_are_some(): void
    {
        $this->page($this->phone(['name' => 'Whole', 'price' => '449.00']))->assertSee('$449<', false)->assertDontSee('$449.00');
        $this->page($this->phone(['name' => 'Cents', 'price' => '449.50']))->assertSee('$449.50');
    }

    public function test_stock_is_in_stock_only_a_few_left_or_out_of_stock(): void
    {
        $plenty = $this->page($this->phone(['name' => 'Plenty', 'qty' => 30]))->getContent();
        $this->assertStringContainsString('data-stock="in"', $plenty);
        $this->assertStringContainsString('In stock', $plenty);
        $this->assertStringNotContainsString('30 left', $plenty, 'the real stock number is not shown when there is plenty');

        $few = $this->page($this->phone(['name' => 'Few', 'qty' => 3]))->getContent();
        $this->assertStringContainsString('data-stock="low"', $few);
        $this->assertStringContainsString('Only 3 left', $few);

        $one = $this->page($this->phone(['name' => 'One', 'qty' => 1]))->getContent();
        $this->assertStringContainsString('Only 1 left', $one);

        $none = $this->page($this->phone(['name' => 'None', 'qty' => 0]))->getContent();
        $this->assertStringContainsString('data-stock="out"', $none);
        $this->assertStringContainsString('Out of stock', $none);
    }

    public function test_add_to_cart_is_offered_unless_the_product_is_out_of_stock(): void
    {
        $this->assertMatchesRegularExpression('~<button[^>]*id="add-to-cart-btn"[^>]*onclick="addProductToCart\(\)"[^>]*>~', $this->page($this->phone(['name' => 'A', 'qty' => 5]))->getContent());

        $soldOut = $this->page($this->phone(['name' => 'B', 'qty' => 0]))->getContent();
        $this->assertMatchesRegularExpression('~<button[^>]*id="add-to-cart-btn"[^>]*\sdisabled(?=[\s>=])[^>]*>~', $soldOut);
        $this->assertDoesNotMatchRegularExpression('~id="add-to-cart-btn"[^>]*onclick=~', $soldOut, 'a sold-out product cannot be added from the page');
    }

    public function test_the_buy_box_can_be_linked_to_with_the_buy_anchor(): void
    {
        $this->assertMatchesRegularExpression('~\bid="buy"~', $this->page($this->phone())->getContent());
    }

    public function test_the_cart_gets_the_same_product_data_the_shop_cards_use(): void
    {
        $product = $this->phone(['brand_id' => $this->makeBrand('Samsung')->id]);

        $data = $this->cartProduct($this->page($product)->getContent());

        $this->assertSame($product->id, $data['id']);
        $this->assertSame('Galaxy S24 Ultra', $data['name']);
        $this->assertSame('Samsung', $data['brand']);
        $this->assertSame('phones', $data['category']);
        $this->assertEquals(1299.0, $data['price']);
        $this->assertSame('https://images.example.test/s24.jpg', $data['image']);
        $this->assertSame('/product/'.$product->id, $data['url']);
    }

    public function test_a_product_whose_brand_or_category_is_switched_off_has_no_page(): void
    {
        $offBrand = $this->phone(['name' => 'Off brand', 'brand_id' => $this->makeBrand('Gone')->id]);
        Brand::where('name', 'Gone')->update(['is_active' => false]);
        $offCategory = $this->phone(['name' => 'Off category', 'category' => 'laptops']);
        Category::where('slug', 'laptops')->update(['is_active' => false]);

        $this->get(route('product', $offBrand))->assertNotFound();
        $this->get(route('product', $offCategory))->assertNotFound();
    }

    public function test_an_unknown_or_malformed_address_is_a_404(): void
    {
        $this->get('/product/999999')->assertNotFound();
        $this->get('/product/abc')->assertNotFound();
        $this->get('/product/1abc')->assertNotFound();
        $this->get('/product/-1')->assertNotFound();
    }

    public function test_the_breadcrumb_leads_back_to_the_shop_and_the_category(): void
    {
        $html = $this->page($this->phone())->getContent();

        $this->assertMatchesRegularExpression('~<nav[^>]*aria-label="Breadcrumb"[^>]*>.*?</nav>~s', $html);
        preg_match('~<nav[^>]*aria-label="Breadcrumb"[^>]*>(.*?)</nav>~s', $html, $nav);
        $this->assertStringContainsString('href="'.route('shop').'"', $nav[1]);
        $this->assertStringContainsString('href="'.route('shop.category', 'phones').'"', $nav[1]);
        $this->assertStringContainsString('Phones', $nav[1]);
        $this->assertStringContainsString('aria-current="page"', $nav[1]);
    }

    public function test_a_product_in_an_old_unknown_category_still_has_a_page_without_a_category_crumb(): void
    {
        $product = $this->phone(['category' => 'Apple']);

        $html = $this->page($product)->getContent();

        preg_match('~<nav[^>]*aria-label="Breadcrumb"[^>]*>(.*?)</nav>~s', $html, $nav);
        $this->assertStringContainsString('href="'.route('shop').'"', $nav[1]);
        $this->assertStringNotContainsString('/shop/Apple', $nav[1]);
    }

    public function test_related_products_are_other_buyable_products_of_the_same_category(): void
    {
        $main = $this->phone(['name' => 'Main phone']);
        foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $n) {
            $this->phone(['name' => "Other phone {$n}"]);
        }
        $this->phone(['name' => 'A laptop', 'category' => 'laptops']);
        $this->phone(['name' => 'Hidden brand phone', 'brand_id' => $this->makeBrand('Gone')->id]);
        Brand::where('name', 'Gone')->update(['is_active' => false]);

        $html = $this->page($main)->getContent();

        preg_match('~<section[^>]*aria-label="Related products"[^>]*>(.*?)</section>~s', $html, $section);
        $this->assertNotEmpty($section, 'no related products section');
        $this->assertSame(4, substr_count($section[1], 'data-related-product'), 'four related products, no more');
        foreach (['One', 'Two', 'Three', 'Four'] as $n) {
            $this->assertStringContainsString("Other phone {$n}", $section[1]);
        }
        $this->assertStringNotContainsString('Other phone Five', $section[1], 'the first four by order of adding');
        $this->assertStringNotContainsString('Main phone', $section[1], 'the product is not related to itself');
        $this->assertStringNotContainsString('A laptop', $section[1]);
        $this->assertStringNotContainsString('Hidden brand phone', $section[1]);
        $this->assertStringContainsString('href="'.route('product', Product::where('name', 'Other phone One')->first()).'"', $section[1]);
    }

    public function test_there_is_no_related_section_when_the_category_has_nothing_else(): void
    {
        $html = $this->page($this->phone())->getContent();

        $this->assertStringNotContainsString('aria-label="Related products"', $html);
    }

    public function test_search_engines_get_a_description_a_canonical_address_and_a_preview(): void
    {
        $product = $this->phone();

        $html = $this->page($product)->getContent();

        $this->assertStringContainsString('<meta name="description" content="200MP camera, built-in S Pen and a 5000mAh battery.">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('product', $product).'">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Galaxy S24 Ultra">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://images.example.test/s24.jpg">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.route('product', $product).'">', $html);
    }

    public function test_the_meta_description_is_generated_when_the_product_has_none_and_is_never_too_long(): void
    {
        $bare = $this->makeProduct(['name' => 'Bare Phone', 'description' => null, 'brand_id' => $this->makeBrand('Acme')->id]);
        $this->assertStringContainsString('<meta name="description" content="Bare Phone by Acme at ICTTech">', $this->page($bare)->getContent());

        $long = $this->phone(['name' => 'Long', 'description' => str_repeat('word ', 100)]);
        preg_match('~<meta name="description" content="([^"]*)">~', $this->page($long)->getContent(), $m);
        $this->assertLessThanOrEqual(160, mb_strlen($m[1]));
    }

    public function test_an_uploaded_picture_gets_an_absolute_address_in_the_preview(): void
    {
        $product = $this->phone(['image' => '/uploads/products/abc123.png']);

        $html = $this->page($product)->getContent();

        $this->assertStringContainsString('<meta property="og:image" content="'.url('/uploads/products/abc123.png').'">', $html);
        $this->assertSame([url('/uploads/products/abc123.png')], $this->structuredData($html)['image']);
    }

    public function test_the_structured_product_data_has_the_price_and_availability(): void
    {
        $product = $this->phone(['brand_id' => $this->makeBrand('Samsung')->id]);

        $data = $this->structuredData($this->page($product)->getContent());

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Product', $data['@type']);
        $this->assertSame('Galaxy S24 Ultra', $data['name']);
        $this->assertSame('Samsung', $data['brand']['name']);
        $this->assertSame('Offer', $data['offers']['@type']);
        $this->assertSame('1299.00', $data['offers']['price']);
        $this->assertSame('USD', $data['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $data['offers']['availability']);
        $this->assertSame(route('product', $product), $data['offers']['url']);

        $soldOut = $this->structuredData($this->page($this->phone(['name' => 'Sold out', 'qty' => 0]))->getContent());
        $this->assertSame('https://schema.org/OutOfStock', $soldOut['offers']['availability']);
    }

    public function test_text_typed_in_the_admin_can_never_run_as_code_on_the_page(): void
    {
        $evil = '"><img src=x onerror=alert(1)><script>alert(1)</script>';
        $product = $this->makeProduct([
            'name' => $evil,
            'type' => $evil,
            'description' => $evil,
            'specs' => [$evil],
            'badge' => $evil,
            'image_alt' => $evil,
            'image' => 'https://images.example.test/ok.jpg',
            'brand_id' => $this->makeBrand($evil)->id,
        ]);

        $html = $this->page($product)->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        // the structured data and the cart data are still valid, readable data
        $this->assertSame($evil, $this->structuredData($html)['name']);
        $this->assertSame($evil, $this->cartProduct($html)['name']);
    }

    public function test_a_picture_address_that_is_not_a_web_or_site_address_is_never_used(): void
    {
        $product = $this->phone(['image' => 'javascript:alert(1)']);

        $html = $this->page($product)->getContent();

        $this->assertStringNotContainsString('javascript:alert(1)', $html);
        $this->assertStringContainsString('product-placeholder', $html);
        $this->assertStringNotContainsString('og:image', $html);
    }

    public function test_a_product_without_a_picture_shows_the_neutral_placeholder_with_its_brand(): void
    {
        $product = $this->phone(['image' => null, 'brand_id' => $this->makeBrand('Samsung')->id]);

        $html = $this->page($product)->getContent();

        $this->assertStringContainsString('product-placeholder', $html);
        $this->assertStringNotContainsString('alt="The Galaxy S24 Ultra with its pen"', $html);
        $this->assertStringNotContainsString('<img', $html, 'no picture to request');
        $this->assertStringNotContainsString('og:image', $html);
        $this->assertArrayNotHasKey('image', $this->structuredData($html));
    }

    public function test_a_picture_that_fails_to_load_swaps_in_the_placeholder(): void
    {
        $html = $this->page($this->phone())->getContent();

        $this->assertMatchesRegularExpression('~<img[^>]*onerror="this\.style\.display=\'none\'; this\.nextElementSibling\.style\.display=\'flex\';"[^>]*/?>\s*<div class="product-placeholder[^"]*\bhidden\b~s', $html);
    }

    public function test_the_heart_starts_filled_for_a_product_the_customer_has_saved(): void
    {
        $product = $this->phone();
        $customer = $this->makeCustomer();
        $customer->favoriteProducts()->attach($product->id);

        // a visitor who is not signed in sees an empty heart ...
        $this->assertMatchesRegularExpression('~<button[^>]*id="favorite-btn"[^>]*aria-pressed="false"~', $this->page($product)->getContent());

        // ... and the signed-in customer who saved it sees a filled one
        $saved = $this->actingAs($customer)->get(route('product', $product))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<button[^>]*id="favorite-btn"[^>]*aria-pressed="true"~', $saved);
    }

    public function test_the_shop_and_favorites_data_carry_each_products_page_address(): void
    {
        $product = $this->phone();
        $customer = $this->makeCustomer();
        $customer->favoriteProducts()->attach($product->id);

        $shop = $this->get(route('shop'))->assertOk();
        $this->assertSame('/product/'.$product->id, $shop->viewData('products')->first()['url']);

        $favorites = $this->actingAs($customer)->getJson(route('favorites'))->assertOk()->json();
        $this->assertSame('/product/'.$product->id, $favorites[0]['url']);
    }
}
