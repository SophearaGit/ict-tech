<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * Paying by bank transfer is done by hand: the customer places the order, is shown the shop's own account
 * and the order number to use as the transfer note, and the admin marks the order paid after checking the
 * bank app. Nothing pretends to take a payment, and no customer detail goes to a third-party site.
 */
class PaymentInstructionsTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    private function shopAccount(array $overrides = []): void
    {
        config(['shop.payment' => $overrides + [
            'bank' => 'ABA Bank',
            'account_name' => 'ICT Tech Co., Ltd.',
            'account_number' => '000 123 456',
            'qr_image' => null,
        ]]);
    }

    private function placeOrder(User $customer, string $method, array $overrides = [])
    {
        $product = $this->makeProduct(['price' => '120.50', 'qty' => 20]);

        return $this->actingAs($customer)->postJson('/checkout', $overrides + [
            'phone' => '012 345 678',
            'address' => 'Street 1, Phnom Penh',
            'payment_method' => $method,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);
    }

    public function test_a_bank_transfer_order_comes_back_with_the_account_the_amount_and_the_reference(): void
    {
        $this->shopAccount();

        $response = $this->placeOrder($this->makeCustomer(), 'aba')->assertOk();

        $number = $response->json('order.number');
        $this->assertMatchesRegularExpression('/^ORD-\d{6}$/', $number);
        // assertEquals: JSON writes the amount 241.0 as 241, which is the same number.
        $this->assertEquals([
            'reference' => $number,
            'amount' => 241.0,
            'bank' => 'ABA Bank',
            'account_name' => 'ICT Tech Co., Ltd.',
            'account_number' => '000 123 456',
            'qr_image' => null,
            'configured' => true,
        ], $response->json('payment'));
        $this->assertSame('pending', Order::firstOrFail()->status); // nothing is paid until the admin says so
    }

    public function test_cash_on_delivery_has_no_payment_instructions(): void
    {
        $this->shopAccount();

        $this->placeOrder($this->makeCustomer(), 'cod')->assertOk()->assertJsonPath('payment', null);
    }

    public function test_without_account_details_the_order_still_works_and_says_the_shop_will_get_in_touch(): void
    {
        $this->shopAccount(['account_name' => null, 'account_number' => '']);

        $payment = $this->placeOrder($this->makeCustomer(), 'aba')->assertOk()->json('payment');

        $this->assertFalse($payment['configured']);
        $this->assertNull($payment['account_number']);
        $this->assertNotEmpty($payment['reference']);
    }

    public function test_the_shops_own_qr_picture_is_offered_only_when_it_is_a_real_image_inside_the_site(): void
    {
        $customer = $this->makeCustomer();

        $this->shopAccount(['qr_image' => 'favicon.ico']); // exists in public/ but is not a png/jpg/webp picture
        $this->assertNull($this->placeOrder($customer, 'aba')->json('payment.qr_image'));

        $this->shopAccount(['qr_image' => 'assets/img/does-not-exist.png']);
        $this->assertNull($this->placeOrder($customer, 'aba')->json('payment.qr_image'));

        $this->shopAccount(['qr_image' => '../.env']);
        $this->assertNull($this->placeOrder($customer, 'aba')->json('payment.qr_image'));

        $this->shopAccount(['qr_image' => 'https://evil.example/qr.png']);
        $this->assertNull($this->placeOrder($customer, 'aba')->json('payment.qr_image'));

        $this->shopAccount(['qr_image' => 'assets/img/ICT.jpg']); // a real picture that ships in public/
        $this->assertSame(url('assets/img/ICT.jpg'), $this->placeOrder($customer, 'aba')->json('payment.qr_image'));
    }

    public function test_my_orders_repeat_the_instructions_only_while_a_bank_transfer_is_waiting_to_be_paid(): void
    {
        $this->shopAccount();
        $customer = $this->makeCustomer();
        $this->placeOrder($customer, 'aba')->assertOk();
        $this->placeOrder($customer, 'cod')->assertOk();
        $this->placeOrder($customer, 'aba')->assertOk();

        $paid = Order::where('payment_method', 'aba')->orderBy('id')->firstOrFail();
        $paid->update(['status' => Order::STATUS_PAID]);

        $orders = collect($this->actingAs($customer)->getJson('/orders')->assertOk()->json())->keyBy('number');

        $this->assertNull($orders[$paid->number]['payment'], 'a paid order needs no instructions');
        $this->assertNull($orders[Order::where('payment_method', 'cod')->value('number')]['payment']);
        $waiting = $orders[Order::where('payment_method', 'aba')->where('status', 'pending')->value('number')];
        $this->assertSame($waiting['number'], $waiting['payment']['reference']);
        $this->assertSame('000 123 456', $waiting['payment']['account_number']);
    }

    public function test_the_shop_no_longer_shows_a_fake_qr_or_sends_a_phone_number_to_another_site(): void
    {
        $script = file_get_contents(public_path('assets/js/script.js'));

        $this->assertStringNotContainsString('qrserver', $script);
        $this->assertStringNotContainsString('demo QR', $script);
        $this->assertStringNotContainsString('no real payment is processed', $script);
        $this->assertStringNotContainsString('phone:${', $script);
    }
}
