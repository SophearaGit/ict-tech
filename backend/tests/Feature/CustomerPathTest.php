<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

class CustomerPathTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    public function test_the_public_menu_has_no_admin_link_but_staff_can_still_reach_the_login(): void
    {
        foreach (['/', '/shop', '/contact'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('href="'.route('admin-login').'"', false);
        }

        $this->get(route('admin-login'))->assertOk();
    }

    public function test_a_guest_opening_favorites_sees_why_they_need_to_sign_in(): void
    {
        $this->get(route('favorites'))->assertOk()
            ->assertSee('Sign in to see your favorites')
            ->assertSee(route('account', ['redirect' => '/favorites']), false);

        $this->getJson(route('favorites'))->assertUnauthorized();
    }

    public function test_a_signed_in_customer_still_gets_their_favorites_list(): void
    {
        $customer = $this->makeCustomer();
        $product = $this->makeProduct(['name' => 'Saved Phone']);
        $customer->favoriteProducts()->attach($product->id);

        $this->actingAs($customer)->get(route('favorites'))->assertOk()
            ->assertDontSee('Sign in to see your favorites')
            ->assertSee('Saved Phone');
    }

    public function test_the_privacy_policy_names_both_ways_to_sign_in(): void
    {
        $this->get(route('privacy'))->assertOk()
            ->assertSee('Email and password')
            ->assertSee('one-time reset code')
            ->assertSee('Google');
    }

    public function test_the_footer_has_no_link_that_goes_nowhere(): void
    {
        $this->get('/shop')->assertOk()->assertDontSee('href="#"', false);
    }
}
