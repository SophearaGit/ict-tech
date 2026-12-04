<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Support\PromoLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * The home page's product tiles ("Learn more", "Buy", "Shop now") used to open the whole shop whatever the tile
 * was about. Each tile now says which product it shows: if the shop sells a product with that name the buttons open
 * its page ("Buy" jumps to the Add to cart box), if not they open that kind of product's category page, and only a
 * tile with neither goes to the whole shop. Add the product in the admin and its tile finds it by itself.
 */
class HomePromoLinksTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    /** The two links a tile with "Learn more" and "Buy" buttons has, found by the tile's heading. */
    private function tileLinks(string $heading): array
    {
        return $this->linksAfter('<h3[^>]*>\s*'.preg_quote($heading, '~').'\s*</h3>', $heading);
    }

    /** The same two links, for a tile that has no heading, found by the sentence under its picture. */
    private function watchTileLinks(): array
    {
        return $this->linksAfter(preg_quote('The most accurate heart rate sensing in a wearable.</p>', '~'), 'ICT Watch');
    }

    private function linksAfter(string $startPattern, string $name): array
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match(
            '~'.$startPattern.'(?:(?!<h3).)*?<a href="([^"]+)"[^>]*>Learn more</a>\s*<a href="([^"]+)"[^>]*>Buy</a>~s',
            $html,
            $m,
        ), "no tile called {$name} with Learn more and Buy buttons");

        return ['learn' => html_entity_decode($m[1]), 'buy' => html_entity_decode($m[2])];
    }

    public function test_a_tile_opens_the_product_page_when_the_shop_sells_that_product(): void
    {
        $macbook = $this->makeProduct(['name' => 'MacBook Pro 14" M3 Pro', 'category' => 'laptops']);

        $links = $this->tileLinks('MacBook Pro 14"');

        $this->assertSame(route('product', $macbook), $links['learn']);
        $this->assertSame(route('product', $macbook).'#buy', $links['buy'], 'Buy jumps to the Add to cart box');
    }

    public function test_the_match_ignores_capital_letters(): void
    {
        $macbook = $this->makeProduct(['name' => 'macbook PRO 14 inch', 'category' => 'laptops']);

        $this->assertSame(route('product', $macbook), $this->tileLinks('MacBook Pro 14"')['learn']);
    }

    public function test_a_tile_for_a_product_the_shop_does_not_sell_opens_its_category_page(): void
    {
        // the catalog has no MacBook Neo, but it has laptops
        $this->makeProduct(['name' => 'Dell XPS', 'category' => 'laptops']);

        $links = $this->tileLinks('MacBook Neo');

        $this->assertSame(route('shop.category', 'laptops'), $links['learn']);
        $this->assertSame(route('shop.category', 'laptops'), $links['buy'], 'a category page has no Add to cart box to jump to');
    }

    public function test_the_phone_tiles_open_the_phones_page_until_the_product_exists(): void
    {
        $this->assertSame(route('shop.category', 'phones'), $this->tileLinks('Samsung Galaxy S26')['learn']);
        $this->assertSame(route('shop.category', 'phones'), $this->tileLinks('iPhone Duo')['learn']);

        // adding the product in the admin is all it takes: the tile finds it by name
        $s26 = $this->makeProduct(['name' => 'Samsung Galaxy S26 Ultra', 'category' => 'phones']);

        $this->assertSame(route('product', $s26), $this->tileLinks('Samsung Galaxy S26')['learn']);
    }

    public function test_a_tile_with_no_product_and_no_category_opens_the_whole_shop(): void
    {
        $links = $this->watchTileLinks();

        $this->assertSame(route('shop'), $links['learn']);
        $this->assertSame(route('shop'), $links['buy']);
    }

    public function test_a_product_that_is_hidden_is_never_linked(): void
    {
        $hidden = $this->makeProduct(['name' => 'MacBook Pro 14 hidden', 'category' => 'laptops', 'brand_id' => $this->makeBrand('Gone')->id]);
        Brand::where('name', 'Gone')->update(['is_active' => false]);

        $learn = $this->tileLinks('MacBook Pro 14"')['learn'];

        $this->assertNotSame(route('product', $hidden), $learn);
        $this->assertSame(route('shop.category', 'laptops'), $learn);
    }

    public function test_a_category_that_is_switched_off_is_not_linked_either(): void
    {
        Category::where('slug', 'laptops')->update(['is_active' => false]);

        $this->assertSame(route('shop'), $this->tileLinks('MacBook Neo')['learn']);
    }

    public function test_the_second_iphone_duo_tile_opens_the_phones_page_too(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<h3[^>]*>\s*iPhone Duo\s*</h3>(?:(?!<h3).)*?<a href="([^"]+)"[^>]*>Shop now</a>~s', $html, $m));
        $this->assertSame(route('shop.category', 'phones'), html_entity_decode($m[1]));
    }

    public function test_the_first_visit_offer_opens_the_product_it_advertises(): void
    {
        $a54 = $this->makeProduct(['name' => 'Galaxy A54 5G', 'category' => 'phones']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<a href="([^"]+)"[^>]*>\s*Shop the deal\s*</a>~s', $html, $m));
        $this->assertSame(route('product', $a54), html_entity_decode($m[1]));
    }

    public function test_the_helper_gives_the_first_product_that_matches_and_never_a_blank_search(): void
    {
        $first = $this->makeProduct(['name' => 'Laptop One']);
        $this->makeProduct(['name' => 'Laptop Two']);
        $promo = app(PromoLinks::class);

        $this->assertSame(route('product', $first), $promo->to('Laptop'));
        $this->assertSame(route('shop'), $promo->to('   '), 'a blank name matches nothing');
        $this->assertSame(route('shop'), $promo->to('Nothing like it', 'does-not-exist'));
    }

    public function test_every_home_button_that_goes_to_the_shop_still_works(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // the hero button and the closing banner still open the whole shop
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="'.route('shop').'"'));
    }
}
