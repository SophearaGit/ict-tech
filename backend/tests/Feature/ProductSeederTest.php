<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_brands_and_links_every_product(): void
    {
        $this->seed(ProductSeeder::class);

        $this->assertSame(23, Product::count());
        $this->assertSame(
            ['Anker', 'Apple', 'Asus', 'Dell', 'Samsung', 'Sony', 'Xiaomi'],
            Brand::orderBy('name')->pluck('name')->all(),
        );
        $this->assertTrue(Product::with('brand')->get()->every(fn (Product $p) => $p->brand !== null));
    }

    public function test_running_the_seeder_twice_never_duplicates_a_product(): void
    {
        $this->seed(ProductSeeder::class);
        $this->seed(ProductSeeder::class);

        $this->assertSame(23, Product::count());
        $this->assertSame(7, Brand::count());
    }

    public function test_no_starting_product_uses_a_dead_photo_link_or_shares_a_photo(): void
    {
        $this->seed(ProductSeeder::class);

        $photos = Product::whereNotNull('image')->pluck('image');
        $this->assertSame($photos->count(), $photos->unique()->count(), 'two products share one photo');

        // Unsplash has removed these three photos (their addresses answer 404). Such a product shows the shop's
        // neutral placeholder until the admin uploads its real picture.
        foreach (['1695048133142-1a20484d2569', '1706220612290-b9b8ce0a6f59', '1563208958-71f7b485dd77'] as $dead) {
            $this->assertFalse($photos->contains(fn (string $url) => str_contains($url, $dead)), "the removed photo {$dead} is still used");
        }

        $this->assertSame(0, Product::whereNull('image')->whereNotNull('image_alt')->count(), 'a product without a photo still describes one');
    }
}
