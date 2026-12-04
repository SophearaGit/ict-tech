<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use App\Support\ProductImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Concerns\MakesLogoFiles;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * An admin can give a product its own picture (and take it off again). Products used to be able to get a
 * picture only from the starting data, so anything added in the admin showed no picture at all. A stored
 * picture is a file in public/uploads/products; the product's `image` column holds its site address
 * (/uploads/products/<random>.png), which the shop already knows how to show. Pictures that are web addresses
 * (the old Unsplash links) are never touched by any of this.
 */
class AdminProductImageTest extends TestCase
{
    use MakesLogoFiles, MakesShopData, RefreshDatabase;

    private const REFUSED = 'The picture must be a PNG, JPG or WebP image under 800 KB.';

    private string $imageDir;

    private ?Admin $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->imageDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'product-images-'.bin2hex(random_bytes(6));
        config(['shop.product_images.dir' => $this->imageDir]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->imageDir));
    }

    private function actingAsAdmin(): static
    {
        $this->admin ??= $this->makeAdmin();

        return $this->actingAs($this->admin, 'admin');
    }

    private function photo(int $size = 120, string $name = 'photo.png'): UploadedFile
    {
        return $this->fakeLogo($name, $size, $size);
    }

    private function putImage(Product $product, ?UploadedFile $file)
    {
        return $this->actingAsAdmin()->post(route('admin-products.image.store', $product), array_filter(['image' => $file]), ['Accept' => 'application/json']);
    }

    /** A product that already has a stored picture (saved through the real storage class). */
    private function productWithPhoto(array $overrides = []): Product
    {
        $product = $this->makeProduct($overrides + ['image_alt' => 'Old description of the photo']);
        $product->update(['image' => app(ProductImageStorage::class)->store($this->photo())]);

        return $product;
    }

    private function filesInFolder(): array
    {
        return $this->logoFilesIn($this->imageDir);
    }

    public function test_a_photo_can_be_added_to_a_product(): void
    {
        $product = $this->makeProduct(['image' => null, 'image_alt' => null]);

        $response = $this->putImage($product, $this->photo())->assertOk();

        $files = $this->filesInFolder();
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $files[0]);
        $this->assertSame('/uploads/products/'.$files[0], $response->json('image'));
        $this->assertSame('/uploads/products/'.$files[0], $product->fresh()->image);
    }

    public function test_the_stored_address_is_one_the_shop_scripts_accept(): void
    {
        $product = $this->makeProduct(['image' => null]);
        $address = $this->putImage($product, $this->photo())->assertOk()->json('image');

        // safeImageUrl (script.js) lets through http(s) addresses and site paths that start with one slash.
        $this->assertMatchesRegularExpression('~^/(?!/)~', $address);
    }

    public function test_a_new_photo_replaces_the_old_one_and_the_old_file_is_deleted(): void
    {
        $product = $this->productWithPhoto();
        $old = $product->image;

        $response = $this->putImage($product, $this->photo(140, 'new.png'))->assertOk();

        $files = $this->filesInFolder();
        $this->assertCount(1, $files);
        $this->assertNotSame($old, '/uploads/products/'.$files[0]);
        $this->assertSame('/uploads/products/'.$files[0], $response->json('image'));
    }

    public function test_the_old_description_of_a_photo_is_dropped_when_the_photo_changes(): void
    {
        $product = $this->productWithPhoto();

        $this->putImage($product, $this->photo())->assertOk()->assertJsonPath('imageAlt', null);
        $this->assertNull($product->fresh()->image_alt);
    }

    public function test_a_starting_data_photo_that_is_a_web_address_is_replaced_without_touching_anything_else(): void
    {
        $product = $this->makeProduct(['image' => 'https://images.unsplash.com/photo-1?w=600&q=80']);

        $this->putImage($product, $this->photo())->assertOk();

        $this->assertStringStartsWith('/uploads/products/', $product->fresh()->image);
        $this->assertCount(1, $this->filesInFolder());
    }

    public function test_a_refused_file_keeps_the_old_photo(): void
    {
        $product = $this->productWithPhoto();
        $old = $product->image;

        $this->putImage($product, $this->uploadWithContent('just some text, not a picture', 'x.png'))
            ->assertUnprocessable()->assertJsonPath('errors.image.0', self::REFUSED);

        $this->assertSame($old, $product->fresh()->image);
        $this->assertCount(1, $this->filesInFolder());
    }

    public function test_a_script_disguised_as_a_picture_is_refused(): void
    {
        $product = $this->makeProduct(['image' => null]);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        $this->putImage($product, $this->uploadWithContent($svg, 'logo.png'))->assertUnprocessable();

        $this->assertSame([], $this->filesInFolder());
        $this->assertNull($product->fresh()->image);
    }

    public function test_a_file_over_800_kb_is_refused_with_the_plain_message(): void
    {
        $product = $this->makeProduct(['image' => null]);

        $this->putImage($product, UploadedFile::fake()->create('big.png', 900))
            ->assertUnprocessable()->assertJsonPath('errors.image.0', self::REFUSED);

        $this->assertSame([], $this->filesInFolder());
    }

    public function test_a_tiny_picture_is_refused_because_it_would_look_blurry(): void
    {
        $product = $this->makeProduct(['image' => null]);

        $this->putImage($product, $this->photo(50))
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'The picture must be between 100 and 4000 pixels wide and tall.');
    }

    public function test_the_request_must_carry_a_file(): void
    {
        $product = $this->makeProduct(['image' => null]);

        $this->putImage($product, null)->assertUnprocessable()->assertJsonValidationErrors(['image']);
    }

    public function test_a_photo_can_be_removed_and_its_file_is_deleted(): void
    {
        $product = $this->productWithPhoto();

        $this->actingAsAdmin()->deleteJson(route('admin-products.image.destroy', $product))
            ->assertOk()->assertJsonPath('image', null)->assertJsonPath('imageAlt', null);

        $this->assertSame([], $this->filesInFolder());
        $this->assertNull($product->fresh()->image);
    }

    public function test_removing_a_web_address_photo_just_clears_it(): void
    {
        $product = $this->makeProduct(['image' => 'https://images.unsplash.com/photo-1?w=600&q=80']);

        $this->actingAsAdmin()->deleteJson(route('admin-products.image.destroy', $product))
            ->assertOk()->assertJsonPath('image', null);

        $this->assertNull($product->fresh()->image);
    }

    public function test_a_stored_value_can_never_make_the_server_delete_a_file_outside_the_photo_folder(): void
    {
        $outside = tempnam(sys_get_temp_dir(), 'keep-me');
        $this->beforeApplicationDestroyed(fn () => @unlink($outside));

        $storage = app(ProductImageStorage::class);
        $storage->delete('/uploads/products/../../'.basename($outside));
        $storage->delete('../'.basename($outside));
        $storage->delete($outside);
        $storage->delete(null);
        $storage->delete('https://example.test/uploads/products/'.basename($outside));

        $this->assertFileExists($outside);
    }

    public function test_deleting_a_product_deletes_its_photo_file(): void
    {
        $product = $this->productWithPhoto();

        $this->actingAsAdmin()->deleteJson(route('admin-products.destroy', $product))->assertOk();

        $this->assertSame([], $this->filesInFolder());
    }

    public function test_the_admin_product_list_carries_the_stored_address(): void
    {
        $product = $this->productWithPhoto();

        $listed = collect($this->actingAsAdmin()->getJson(route('admin-products.index'))->assertOk()->json())->firstWhere('id', (string) $product->id);

        $this->assertSame($product->image, $listed['image']);
    }

    public function test_a_folder_the_server_cannot_write_gives_a_clear_message_and_keeps_the_old_photo(): void
    {
        $product = $this->productWithPhoto();
        $old = $product->image;
        $goodDir = $this->imageDir;

        $file = tempnam(sys_get_temp_dir(), 'not-a-folder');
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        config(['shop.product_images.dir' => $file.DIRECTORY_SEPARATOR.'products']);

        $this->putImage($product, $this->photo())
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'The picture could not be saved. The folder public/uploads/products is not writable on the server.');

        $this->assertSame($old, $product->fresh()->image);
        $this->assertCount(1, $this->logoFilesIn($goodDir), 'the old file is still there');
    }

    public function test_staff_admins_can_change_photos_too_but_guests_cannot(): void
    {
        $product = $this->makeProduct(['image' => null]);

        $this->post(route('admin-products.image.store', $product), ['image' => $this->photo()], ['Accept' => 'application/json'])
            ->assertRedirect(route('admin-login'));
        $this->deleteJson(route('admin-products.image.destroy', $product))->assertRedirect(route('admin-login'));

        $this->actingAs($this->makeStaff(), 'admin')
            ->post(route('admin-products.image.store', $product), ['image' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk();
    }

    public function test_the_admin_page_has_the_photo_controls(): void
    {
        $html = $this->actingAsAdmin()->get(route('admin-view'))->assertOk()->getContent();

        $this->assertStringContainsString('id="m-photo-input"', $html, 'edit window');
        $this->assertStringContainsString('id="f-photo-input"', $html, 'add form');
    }
}
