<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

/**
 * Nothing that takes a password, a code or free text may be tried without limit: otherwise a password,
 * a 6-digit reset code or an inbox can be attacked by a script.
 */
class RateLimitTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    private const PASSWORD = 'Correct-pass-1';

    private function customer(string $email = 'buyer@example.test'): User
    {
        return User::create(['name' => 'Buyer', 'email' => $email, 'password' => self::PASSWORD]);
    }

    /** The same request from a given address, so a test can show a limit does not depend on the address. */
    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_customer_login_is_locked_after_five_wrong_passwords_even_for_the_right_one(): void
    {
        $this->customer();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('login'), ['email' => 'buyer@example.test', 'password' => 'wrong-'.$i])->assertStatus(422);
        }

        $this->postJson(route('login'), ['email' => 'buyer@example.test', 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error', 'Too many attempts. Please wait a minute and try again.');
        $this->assertGuest();
    }

    public function test_one_locked_email_does_not_lock_other_customers_on_the_same_address(): void
    {
        $this->customer();
        $this->customer('other@example.test');

        for ($i = 0; $i < 6; $i++) {
            $this->postJson(route('login'), ['email' => 'buyer@example.test', 'password' => 'wrong-'.$i]);
        }

        $this->postJson(route('login'), ['email' => 'other@example.test', 'password' => self::PASSWORD])->assertOk();
    }

    public function test_admin_login_is_locked_after_five_wrong_passwords_even_for_the_right_one(): void
    {
        $this->makeAdmin(); // owner@example.test / S3cret-pass!

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin-login.attempt'), ['email' => 'owner@example.test', 'password' => 'wrong-'.$i])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('admin-login.attempt'), ['email' => 'owner@example.test', 'password' => 'S3cret-pass!'])
            ->assertRedirect()
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Please wait a minute and try again.']);
        $this->assertGuest('admin');
    }

    public function test_admin_login_does_not_stay_signed_in_for_years_unless_asked(): void
    {
        $this->makeAdmin();

        $plain = $this->post(route('admin-login.attempt'), ['email' => 'owner@example.test', 'password' => 'S3cret-pass!']);
        $plain->assertRedirect(route('admin-view'));
        $this->assertSame([], $this->rememberCookies($plain));

        $this->post(route('admin-logout'));

        $remembered = $this->post(route('admin-login.attempt'), ['email' => 'owner@example.test', 'password' => 'S3cret-pass!', 'remember' => '1']);
        $this->assertNotSame([], $this->rememberCookies($remembered));
    }

    /** @return list<string> */
    private function rememberCookies($response): array
    {
        return collect($response->headers->getCookies())
            ->map(fn ($cookie) => $cookie->getName())
            ->filter(fn (string $name) => str_starts_with($name, 'remember_'))
            ->values()
            ->all();
    }

    public function test_forgot_password_sends_at_most_three_codes_an_hour_to_one_email(): void
    {
        Mail::fake();
        $this->customer();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson(route('password.email'), ['email' => 'buyer@example.test'])->assertOk();
        }

        $this->postJson(route('password.email'), ['email' => 'buyer@example.test'])
            ->assertStatus(429)
            ->assertJsonPath('ok', false);
        Mail::assertSentCount(3);
    }

    public function test_wrong_reset_codes_burn_the_code_whatever_address_they_come_from(): void
    {
        $this->customer();
        DB::table('password_reset_tokens')->insert([
            'email' => 'buyer@example.test', 'token' => Hash::make('123456'), 'created_at' => now(),
        ]);

        // Five wrong guesses, each from a different address (a script spreading its attempts).
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4', '10.0.0.5'] as $i => $ip) {
            $this->fromIp($ip)->postJson(route('password.update'), [
                'email' => 'buyer@example.test', 'code' => '00000'.$i, 'password' => 'Brand-new-pass-1',
            ])->assertStatus(422)->assertJsonPath('error', 'Invalid or expired code.');
        }

        // The right code no longer works: the guessing has used the code up.
        $this->fromIp('10.0.0.9')->postJson(route('password.update'), [
            'email' => 'buyer@example.test', 'code' => '123456', 'password' => 'Brand-new-pass-1',
        ])->assertStatus(422)->assertJsonPath('error', 'Too many wrong codes. Please request a new code.');

        $this->assertNull(DB::table('password_reset_tokens')->where('email', 'buyer@example.test')->first());
        $this->assertTrue(Hash::check(self::PASSWORD, User::where('email', 'buyer@example.test')->value('password')));
    }

    public function test_a_right_code_still_works_before_the_limit(): void
    {
        $this->customer();
        DB::table('password_reset_tokens')->insert([
            'email' => 'buyer@example.test', 'token' => Hash::make('123456'), 'created_at' => now(),
        ]);

        $this->postJson(route('password.update'), ['email' => 'buyer@example.test', 'code' => '000000', 'password' => 'Brand-new-pass-1'])
            ->assertStatus(422);
        $this->postJson(route('password.update'), ['email' => 'buyer@example.test', 'code' => '123456', 'password' => 'Brand-new-pass-1'])
            ->assertOk();

        $this->assertTrue(Hash::check('Brand-new-pass-1', User::where('email', 'buyer@example.test')->value('password')));
    }

    public function test_registration_is_limited_to_ten_accounts_an_hour_from_one_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('register'), ['name' => 'N'.$i, 'email' => "n{$i}@example.test", 'password' => self::PASSWORD])->assertOk();
            $this->post(route('logout'));
        }

        $this->postJson(route('register'), ['name' => 'Late', 'email' => 'late@example.test', 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('ok', false);
        $this->assertNull(User::where('email', 'late@example.test')->first());
    }

    public function test_the_contact_form_accepts_five_messages_an_hour_from_one_address(): void
    {
        $message = ['name' => 'Sam', 'email' => 'sam@example.test', 'subject' => 'Hi', 'message' => 'Hello there'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('contact.submit'), $message)->assertOk();
        }

        $this->postJson(route('contact.submit'), $message)->assertStatus(429)->assertJsonPath('ok', false);
        $this->assertSame(5, ContactMessage::count());
    }

    public function test_the_contact_form_ignores_bots_that_fill_the_hidden_field_and_refuses_huge_messages(): void
    {
        $message = ['name' => 'Bot', 'email' => 'bot@example.test', 'subject' => 'Hi', 'message' => 'Buy now'];

        // A bot gets a normal "ok" (so it learns nothing) but nothing is saved.
        $this->postJson(route('contact.submit'), $message + ['website' => 'http://spam.example'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, ContactMessage::count());

        $this->postJson(route('contact.submit'), ['message' => str_repeat('a', 5001)] + $message)
            ->assertStatus(422)
            ->assertJsonValidationErrors('message');
        $this->postJson(route('contact.submit'), ['message' => str_repeat('a', 5000)] + $message)->assertOk();
        $this->assertSame(1, ContactMessage::count());
    }
}
