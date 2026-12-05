<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * The last polish pass of the storefront review: the customer path should not show a staff link, should say why a
 * guest is asked to sign in for Favorites, and should not carry visible typos or links that go nowhere.
 */
class StorefrontPolishTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    public function test_no_public_page_links_to_the_admin_login(): void
    {
        foreach (['/', '/shop', '/contact', '/privacy', '/account'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString(route('admin-login'), $html, "$url links to the admin login");
        }

        // Taking the link out of the menus must not take the page away: the owner still types the address.
        $this->get(route('admin-login'))->assertOk();
    }

    private const FAVORITES_NOTICE = 'Sign in to see and save your favorites.';

    public function test_a_guest_opening_favorites_is_sent_to_sign_in_with_the_reason(): void
    {
        $this->get('/favorites')
            ->assertRedirect(route('account', ['redirect' => '/favorites', 'reason' => 'favorites']));
    }

    public function test_a_guest_asking_for_favorites_as_json_still_gets_a_401(): void
    {
        $this->getJson('/favorites')
            ->assertStatus(401)
            ->assertExactJson(['ok' => false, 'error' => 'Please sign in.']);
    }

    public function test_the_sign_in_page_explains_why_only_for_the_favorites_gate(): void
    {
        $this->get('/account?reason=favorites')->assertOk()->assertSee(self::FAVORITES_NOTICE);

        $this->get('/account')->assertOk()->assertDontSee(self::FAVORITES_NOTICE);
        $this->get('/account?reason=other')->assertOk()->assertDontSee(self::FAVORITES_NOTICE);

        // Whatever is in the address is never written into the page.
        $markup = '<script>alert(1)</script>';
        $html = $this->get('/account?'.http_build_query(['reason' => $markup]))->assertOk()->getContent();
        $this->assertStringNotContainsString(self::FAVORITES_NOTICE, $html);
        $this->assertStringNotContainsString($markup, $html);

        // Someone already signed in has nothing to sign in to.
        $this->actingAs($this->makeCustomer())->get('/account?reason=favorites')->assertOk()
            ->assertDontSee(self::FAVORITES_NOTICE);
    }

    public function test_the_heart_tap_sends_a_guest_to_sign_in_with_the_same_reason(): void
    {
        $script = file_get_contents(public_path('assets/js/script.js'));

        $this->assertStringContainsString('&reason=favorites', $script);
        $this->assertStringContainsString(self::FAVORITES_NOTICE, $script);
    }

    /** What a shopper can read or click: the page without its scripts and styles. */
    private function shownOn(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        return preg_replace('~<(script|style)\b.*?</\1>~is', '', $html);
    }

    public function test_visible_copy_has_no_stray_question_marks_and_the_contact_intro_reads_properly(): void
    {
        $home = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('buy product ?', $home);
        $this->assertStringNotContainsString('gadgets ?', $home);
        $this->assertStringContainsString('best place to buy products?', $home);
        $this->assertStringContainsString('See our gadgets →', $home);

        $contact = $this->get('/contact')->assertOk()->getContent();

        $this->assertStringContainsString('Questions about a product, an order or a spec? We reply within 24 hours.', $contact);
        $this->assertStringNotContainsString('spec of tech', $contact);
    }

    public function test_no_public_page_has_a_link_that_goes_nowhere(): void
    {
        foreach (['/', '/shop', '/contact', '/privacy'] as $url) {
            $this->assertStringNotContainsString('href="#"', $this->shownOn($url), "$url has a link to nowhere");
        }

        $home = $this->shownOn('/');
        $this->assertStringNotContainsString('Our Story', $home);
        $this->assertStringNotContainsString('>About<', $home, 'the footer still has an About link');
    }

    public function test_the_sign_in_notice_goes_away_when_the_guest_signs_in_on_the_page(): void
    {
        // Signing in or registering redraws only the card, with no page reload, so the notice drawn by the server
        // has to be removed by the page's own script when the welcome view appears.
        $html = $this->get('/account?reason=favorites')->assertOk()->getContent();

        $this->assertStringContainsString('id="favorites-notice"', $html);
        $this->assertMatchesRegularExpression(
            '~function renderWelcome\(user\) \{\s*document\.getElementById\(\'favorites-notice\'\)\?\.remove\(\);~',
            $html,
            'renderWelcome() leaves the "Sign in" notice on screen after the guest has signed in'
        );
    }

    public function test_the_telegram_numbers_stay_visible_as_plain_text(): void
    {
        $html = $this->shownOn('/contact');

        $this->assertStringContainsString('092 702 175', $html);
        $this->assertStringContainsString('096 287 5270', $html);
        $this->assertDoesNotMatchRegularExpression('~<a\b[^>]*>(?:(?!</a>).)*0\d\d \d{3} \d{3,4}~s', $html, 'a Telegram number is still inside a link');
    }
}
