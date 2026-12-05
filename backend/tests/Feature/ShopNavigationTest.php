<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * Finding a product in the shop. The full shop page used to say the same thing three times (the Shop menu, the
 * category tabs and five big category cards) and the products only started 850 px down the page; a category page
 * had no visible heading at all. Now the categories are the Shop menu and one row of tabs, a category page
 * says where you are, and the products start straight after the filters.
 */
class ShopNavigationTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    /** The opening tag of the first element with this id. */
    private function tagWithId(string $html, string $id): string
    {
        $this->assertSame(1, preg_match('~<[a-z]+\s[^>]*\bid="'.preg_quote($id, '~').'"[^>]*>~s', $html, $m), "no #{$id} on the page");

        return $m[0];
    }

    public function test_the_full_shop_page_no_longer_repeats_the_categories_as_big_cards(): void
    {
        $this->makeProduct();

        $html = $this->get('/shop')->assertOk()->getContent();

        $this->assertStringNotContainsString('Browse by category', $html);
        $this->assertStringNotContainsString('cat-card', $html);
    }

    public function test_the_categories_are_still_one_click_away_in_the_menu_and_the_tabs(): void
    {
        // A category is only offered while it has something to buy, so each of the four gets a product.
        foreach (['phones', 'earphones', 'powerbanks', 'laptops'] as $slug) {
            $this->makeProduct(['name' => "Item {$slug}", 'category' => $slug]);
        }

        $html = $this->get('/shop')->assertOk()->getContent();

        // one row of tabs (filled in by shop.js from CATEGORIES) ...
        $this->assertStringContainsString('id="category-tabs"', $html);
        $this->assertStringContainsString("slug: 'phones'", $html);
        // ... and the Shop menu in the header, which opens each category's own page
        foreach (['phones', 'earphones', 'powerbanks', 'laptops'] as $slug) {
            $this->assertStringContainsString('href="'.route('shop.category', $slug).'"', $html, $slug);
        }
    }

    public function test_the_shop_heading_is_short_with_a_plain_subtitle(): void
    {
        $this->makeProduct();

        $html = $this->get('/shop')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<h1[^>]*>\s*Shop Tech\s*</h1>~', $html));
        $this->assertStringContainsString('The best brands, curated.', $html);
        $this->assertStringNotContainsString('Phones · Earphones', $html, 'the categories are no longer listed in the heading');
    }

    public function test_a_category_page_names_its_category_in_a_visible_heading(): void
    {
        $this->makeProduct(['category' => 'phones']);

        $html = $this->get('/shop/phones')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<h1([^>]*)>\s*Phones\s*</h1>~', $html, $h1), 'the category name is the page heading');
        $this->assertStringNotContainsString('sr-only', $h1[1], 'the heading is visible, not hidden');
    }

    public function test_a_category_page_has_a_breadcrumb_back_to_the_whole_shop(): void
    {
        $this->makeProduct(['category' => 'phones']);

        $html = $this->get('/shop/phones')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<nav[^>]*aria-label="Breadcrumb"[^>]*>(.*?)</nav>~s', $html, $nav), 'no breadcrumb');
        $this->assertMatchesRegularExpression('~<a href="'.preg_quote(route('shop'), '~').'"[^>]*>\s*Shop\s*</a>~', $nav[1]);
        $this->assertMatchesRegularExpression('~aria-current="page"[^>]*>\s*Phones\s*<~', $nav[1]);
    }

    public function test_the_full_shop_page_has_no_breadcrumb(): void
    {
        $this->makeProduct();

        $this->assertStringNotContainsString('aria-label="Breadcrumb"', $this->get('/shop')->assertOk()->getContent());
    }

    public function test_a_renamed_category_shows_its_new_name_in_the_heading_and_the_breadcrumb(): void
    {
        $this->makeProduct(['category' => 'phones']);
        Category::where('slug', 'phones')->update(['name' => 'Mobiles']);

        $html = $this->get('/shop/phones')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<h1[^>]*>\s*Mobiles\s*</h1>~', $html));
        $this->assertStringContainsString('Mobiles', $html);
    }

    public function test_the_filter_rows_wrap_on_a_desktop_instead_of_hiding_a_scroll_bar(): void
    {
        $css = file_get_contents(resource_path('views/layouts/app.blade.php'));

        // On a phone the rows scroll sideways (a pill cut off by the screen edge shows there is more); from 768 px
        // they wrap, because a mouse has no way to swipe a row whose scroll bar is hidden.
        $this->assertMatchesRegularExpression('~@media \(min-width: 768px\)\s*\{\s*\.pill-scroll\s*\{[^}]*flex-wrap:\s*wrap~s', $css);
    }

    public function test_the_filter_labels_sit_beside_their_rows_on_wider_screens(): void
    {
        $this->makeProduct();

        $html = $this->get('/shop')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<div class="md:flex md:items-center md:gap-4">\s*<p class="[^"]*md:w-20[^"]*">Category</p>~', $html);
        $this->assertMatchesRegularExpression('~<div class="md:flex md:items-center md:gap-4">\s*<p class="[^"]*md:w-20[^"]*">Brand</p>~', $html);
    }

    public function test_the_header_keeps_shop_marked_as_the_current_section_on_a_product_page(): void
    {
        $product = $this->makeProduct();

        $html = $this->get(route('product', $product))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~data-shop-trigger[^>]*class="[^"]*nav-active-pill~', $html);
        $this->assertDoesNotMatchRegularExpression('~href="'.preg_quote(route('contact'), '~').'" data-nav-link class="[^"]*nav-active-pill~', $html);
    }

    public function test_product_cards_open_the_product_page(): void
    {
        $script = file_get_contents(public_path('assets/js/shop.js'));

        // the picture area and the product name are links to the page the server gave each product (p.url)
        $this->assertMatchesRegularExpression('~<a href="\$\{escapeAttr\(pageUrl\)\}" class="absolute inset-0[^"]*" tabindex="-1" aria-hidden="true"></a>~', $script);
        $this->assertMatchesRegularExpression('~<h3[^>]*>\s*\$\{pageUrl \? `<a href="\$\{escapeAttr\(pageUrl\)\}"~s', $script);
        // a card without an address is still drawn, just not as a link
        $this->assertStringContainsString('const pageUrl = safeImageUrl(p.url);', $script);
    }

    public function test_the_shop_search_copes_with_products_that_have_no_type_description_or_specs(): void
    {
        $script = file_get_contents(public_path('assets/js/shop.js'));

        // products added in the admin have these as null; the old code called .toLowerCase() on them
        $this->assertStringNotContainsString('p.type.toLowerCase()', $script);
        $this->assertStringNotContainsString('p.desc.toLowerCase()', $script);
        $this->assertStringNotContainsString('p.specs.some(', $script);
    }

    public function test_reset_all_also_resets_the_price_menu(): void
    {
        $script = file_get_contents(public_path('assets/js/shop.js'));

        $this->assertMatchesRegularExpression('~function clearAll\(\)\s*\{.*?getElementById\("price-select"\).*?\.value = "all"~s', $script);
    }
}
