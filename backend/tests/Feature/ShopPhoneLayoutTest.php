<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * The shop on a phone: one product per row on a narrow screen (two columns made the cards cramped, with
 * "Add to cart" wrapping onto two lines), and filter rows that run to the edge of the screen so it is clear
 * they scroll sideways. The look itself was checked in a 390 px wide browser frame; these tests keep the
 * classes that produce it from being lost.
 */
class ShopPhoneLayoutTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    /** The opening tag of the element with this id. */
    private function tagWithId(string $html, string $id): string
    {
        $this->assertSame(1, preg_match('~<[a-z]+\s[^>]*\bid="'.preg_quote($id, '~').'"[^>]*>~s', $html, $m), "no #{$id} on the page");

        return $m[0];
    }

    public function test_the_product_grid_is_one_column_on_a_narrow_phone_and_two_from_520_px(): void
    {
        $product = $this->makeProduct();
        $customer = $this->makeCustomer();
        $customer->favoriteProducts()->attach($product->id); // the favorites page only draws its grid when there is one

        $shop = $this->tagWithId($this->get('/shop')->assertOk()->getContent(), 'product-grid');
        $favorites = $this->tagWithId($this->actingAs($customer)->get('/favorites')->assertOk()->getContent(), 'product-grid');

        foreach ([$shop, $favorites] as $grid) {
            $this->assertStringContainsString('grid-cols-1', $grid);
            $this->assertStringContainsString('min-[520px]:grid-cols-2', $grid);
            $this->assertStringContainsString('md:grid-cols-3', $grid);
            $this->assertStringContainsString('lg:grid-cols-4', $grid);
            $this->assertDoesNotMatchRegularExpression('~(?<![:\w-])grid-cols-2~', $grid, 'two columns must not apply on the narrowest screens');
        }
    }

    public function test_the_category_and_brand_rows_run_to_the_screen_edge_on_phones_so_they_clearly_scroll(): void
    {
        $this->makeProduct();
        $html = $this->get('/shop')->assertOk()->getContent();

        foreach (['category-tabs', 'brand-pills'] as $row) {
            $tag = $this->tagWithId($html, $row);

            $this->assertStringContainsString('pill-scroll', $tag);
            $this->assertStringContainsString('-mx-5 px-5', $tag, "#{$row} should bleed to the screen edge on phones");
            $this->assertStringContainsString('sm:mx-0 sm:px-0', $tag, "#{$row} goes back inside the page margins from 640 px");
        }
    }

    public function test_a_category_page_has_the_same_scrolling_brand_row(): void
    {
        $this->makeProduct(['category' => 'phones']);
        $this->makeCategoryIfMissing('phones');

        $tag = $this->tagWithId($this->get('/shop/phones')->assertOk()->getContent(), 'brand-pills');

        $this->assertStringContainsString('-mx-5 px-5', $tag);
    }

    public function test_the_add_to_cart_button_never_wraps_onto_two_lines(): void
    {
        $script = file_get_contents(public_path('assets/js/shop.js'));

        $this->assertMatchesRegularExpression('~onclick="addToCart\(\$\{id\}\)"[^>]*class="[^"]*whitespace-nowrap~s', $script);
    }

    public function test_the_header_fits_a_360_px_phone_with_room_between_the_logo_and_the_icons(): void
    {
        $html = $this->get('/shop')->assertOk()->getContent();

        // Smaller logo, side margins and gaps below 640 px; the roomier sizes come back from sm (640 px).
        $this->assertStringContainsString('class="max-w-7xl mx-auto px-4 sm:px-5 py-4 flex items-center justify-between"', $html);
        $this->assertStringContainsString('text-lg min-[360px]:text-xl sm:text-2xl font-bold', $html);
        $this->assertStringContainsString('class="flex items-center gap-1 sm:gap-2"', $html);
    }

    private function makeCategoryIfMissing(string $slug): void
    {
        Category::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
    }
}
