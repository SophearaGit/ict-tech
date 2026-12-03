<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shop pages print product, brand, category and customer text inside <script> blocks and in the page.
 * Whatever an admin (or a customer's name) contains, it must stay text and never close the script or add markup.
 */
class StorefrontEscapingTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = '</script><script>alert(1)</script><!--<script>';

    private function hostileCatalog(): Product
    {
        $brand = Brand::create(['name' => 'Evil'.self::PAYLOAD]);
        Category::create(['slug' => 'evil', 'name' => 'Evil'.self::PAYLOAD, 'icon' => self::PAYLOAD]);

        return Product::create([
            'name' => 'Phone'.self::PAYLOAD,
            'brand_id' => $brand->id,
            'type' => self::PAYLOAD,
            'category' => 'evil',
            'price' => 10,
            'qty' => 3,
            'description' => self::PAYLOAD,
            'specs' => [self::PAYLOAD],
            'image' => null,
            'image_alt' => self::PAYLOAD,
            'trending' => true,
            'badge' => self::PAYLOAD,
        ]);
    }

    public function test_the_shop_page_keeps_hostile_text_inside_its_data_and_never_opens_a_script(): void
    {
        $this->hostileCatalog();

        $html = $this->get(route('shop'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<!--<script>', $html);
        // The data still reaches the page, as safely encoded JSON.
        $this->assertStringContainsString('JSON.parse(', $html);
        $this->assertStringContainsString('Phone', $html);
    }

    public function test_a_category_page_is_just_as_safe(): void
    {
        $this->hostileCatalog();

        $html = $this->get(route('shop.category', 'evil'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<!--<script>', $html);
    }

    public function test_the_favorites_page_and_a_customers_name_are_safe_too(): void
    {
        $product = $this->hostileCatalog();
        $user = User::create(['name' => 'Eve'.self::PAYLOAD, 'email' => 'eve@example.test', 'password' => 'Correct-pass-1']);
        $user->favoriteProducts()->attach($product->id);

        $this->actingAs($user);
        foreach ([route('favorites'), route('shop'), route('home'), route('account')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('<script>alert(1)', $html, "{$url} lets a name open a script");
            $this->assertStringNotContainsString('<!--<script>', $html, "{$url} lets a name open a comment");
        }
    }
}
