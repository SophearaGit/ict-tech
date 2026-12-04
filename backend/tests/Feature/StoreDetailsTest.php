<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * A shopper should see the same store name, the same copyright year and the same contact email on every page. They
 * used to disagree (NovaDrop on some pages and ICTTech on others, 2025 and 2026, and three different addresses: the
 * Contact page showed one and linked to another, the Privacy page listed a third). The name and the email now live in
 * config('shop.store') and the pages read them from there. The owner confirmed ICTCenter@gmail.com on 2026-12-04.
 */
class StoreDetailsTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    /** Every page a visitor can open, with the sign-in it needs (null = none). */
    private function visitorPages(): array
    {
        return ['/', '/shop', '/contact', '/privacy', '/account', '/admin/login'];
    }

    private function bodyOf(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    private function titleOf(string $html): string
    {
        preg_match('~<title>(.*?)</title>~s', $html, $m);

        return html_entity_decode(trim($m[1] ?? ''));
    }

    public function test_the_store_name_and_email_have_one_home_with_the_confirmed_defaults(): void
    {
        $this->assertSame('ICTTech', config('shop.store.name'));
        $this->assertSame('ICTCenter@gmail.com', config('shop.store.email'));
    }

    public function test_no_page_still_says_novadrop(): void
    {
        $customer = $this->makeCustomer();

        foreach ([...$this->visitorPages(), '/favorites'] as $url) {
            $html = $this->actingAs($customer)->get($url)->assertOk()->getContent();

            // What a shopper can read or click. The scripts keep two old browser-storage keys (novadrop_cart ...)
            // on purpose: renaming them would empty every shopper's saved cart.
            $shown = preg_replace('~<(script|style)\b.*?</\1>~is', '', $html);

            $this->assertStringNotContainsStringIgnoringCase('novadrop', $shown, "$url still mentions NovaDrop");
        }
    }

    public function test_every_page_title_carries_the_store_name(): void
    {
        $customer = $this->makeCustomer();

        foreach ([...$this->visitorPages(), '/favorites'] as $url) {
            $title = $this->titleOf($this->actingAs($customer)->get($url)->assertOk()->getContent());

            $this->assertStringContainsString('ICTTech', $title, "$url has the title \"$title\"");
            $this->assertStringNotContainsString('ICT-Tech', $title, "$url has the title \"$title\"");
        }
    }

    public function test_the_admin_pages_use_the_same_name_in_their_titles(): void
    {
        $admin = $this->makeAdmin();

        $this->assertStringContainsString('ICTTech', $this->titleOf($this->bodyOf('/admin/login')));

        foreach (['/admin/view', '/admin/messages'] as $url) {
            $html = $this->actingAs($admin, 'admin')->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('ICTTech', $this->titleOf($html), $url);
        }
    }

    public function test_every_footer_has_the_current_year_and_the_store_name(): void
    {
        $customer = $this->makeCustomer();
        $year = now()->year;

        foreach (['/', '/shop', '/contact', '/favorites'] as $url) {
            $html = $this->actingAs($customer)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString("© {$year} ICTTech. All rights reserved.", $html, "$url footer");
        }
    }

    public function test_the_year_and_name_follow_the_settings_not_the_page_files(): void
    {
        config(['shop.store.name' => 'Testshop']);
        $this->travelTo(now()->setYear(2031));

        foreach (['/', '/shop', '/contact'] as $url) {
            $this->assertStringContainsString('© 2031 Testshop. All rights reserved.', $this->bodyOf($url), $url);
        }
        $this->assertStringContainsString('Testshop', $this->titleOf($this->bodyOf('/contact')));
        $this->assertStringContainsString('Testshop', $this->bodyOf('/privacy'));
    }

    public function test_the_contact_page_shows_one_email_and_the_link_opens_a_message_to_that_same_address(): void
    {
        $html = $this->bodyOf('/contact');

        $this->assertStringContainsString('href="mailto:ICTCenter@gmail.com"', $html);
        $this->assertMatchesRegularExpression('~>\s*ICTCenter@gmail\.com\s*</a>~', $html);
        $this->assertStringNotContainsString('hello@novadrop.com', $html, 'the old link target is gone');
    }

    public function test_the_privacy_page_gives_the_same_email_as_the_contact_page(): void
    {
        config(['shop.store.email' => 'help@shop.example']);

        foreach (['/contact', '/privacy'] as $url) {
            $html = $this->bodyOf($url);

            $this->assertStringContainsString('href="mailto:help@shop.example"', $html, $url);
            $this->assertStringContainsString('>help@shop.example</a>', $html, $url);
        }
        $this->assertStringNotContainsString('vechakasysothonyeong', $this->bodyOf('/privacy'), 'the old Privacy address is gone');
    }

    public function test_the_contact_address_is_the_only_email_address_a_page_shows_as_the_shops(): void
    {
        foreach (['/', '/shop', '/contact', '/privacy', '/account', '/admin/login'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $shown = preg_replace('~<(script|style)\b.*?</\1>~is', '', $html);
            preg_match_all('~[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}~', $shown, $found);

            // form placeholders (you@example.com, you@email.com) are examples of what to type, not the shop's address
            $addresses = array_filter($found[0], fn (string $a) => ! preg_match('~@(example|email)\.com$~i', $a));

            $this->assertSame([], array_values(array_diff(array_unique($addresses), ['ICTCenter@gmail.com'])), "{$url} shows another address");
        }
    }

    public function test_the_privacy_page_no_longer_claims_a_qr_code_service_is_used(): void
    {
        $html = $this->bodyOf('/privacy');

        $this->assertStringNotContainsStringIgnoringCase('QR code generator', $html);
        $this->assertStringContainsString('Google Fonts', $html);
        $this->assertStringContainsString('OpenStreetMap', $html);
    }
}
