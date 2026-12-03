<?php

namespace Tests\Feature;

use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

/** Customer passwords, what the forgot-password form reveals, and linking a Google sign-in to an existing account. */
class CustomerAccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_password_needs_at_least_eight_characters_to_register(): void
    {
        $this->postJson(route('register'), ['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'abcd123'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error', 'Password must be at least 8 characters.');
        $this->assertSame(0, User::count());

        $this->postJson(route('register'), ['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'abcd1234'])->assertOk();
        $this->assertSame(1, User::count());
    }

    public function test_a_password_over_72_characters_is_refused_because_it_would_be_cut_short(): void
    {
        $this->postJson(route('register'), ['name' => 'Sam', 'email' => 'sam@example.test', 'password' => str_repeat('a', 73)])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Password must be 72 characters or fewer.');
    }

    public function test_a_reset_needs_a_password_of_at_least_eight_characters_and_keeps_the_code(): void
    {
        $user = User::create(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'Correct-pass-1']);
        DB::table('password_reset_tokens')->insert(['email' => 'sam@example.test', 'token' => Hash::make('123456'), 'created_at' => now()]);

        $this->postJson(route('password.update'), ['email' => 'sam@example.test', 'code' => '123456', 'password' => 'short7!'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Password must be at least 8 characters.');

        // The refused attempt did not use up the code, and the old password still works.
        $this->assertNotNull(DB::table('password_reset_tokens')->where('email', 'sam@example.test')->first());
        $this->assertTrue(Hash::check('Correct-pass-1', $user->fresh()->password));

        $this->postJson(route('password.update'), ['email' => 'sam@example.test', 'code' => '123456', 'password' => 'Longer-pass-2'])->assertOk();
    }

    public function test_forgot_password_answers_the_same_whether_or_not_the_email_has_an_account(): void
    {
        Mail::fake();
        User::create(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'Correct-pass-1']);

        $known = $this->postJson(route('password.email'), ['email' => 'sam@example.test'])->assertOk();
        $unknown = $this->postJson(route('password.email'), ['email' => 'nobody@example.test'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        Mail::assertSent(PasswordResetCodeMail::class, 1);
        Mail::assertSent(PasswordResetCodeMail::class, fn ($mail) => $mail->hasTo('sam@example.test'));
        $this->assertNull(DB::table('password_reset_tokens')->where('email', 'nobody@example.test')->first());
    }

    private function googleSignsIn(string $email, string $name = 'Real Person'): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn($email);
        $googleUser->shouldReceive('getName')->andReturn($name);
        $googleUser->shouldReceive('getNickname')->andReturn(null);
        Socialite::shouldReceive('driver->user')->andReturn($googleUser);
    }

    public function test_google_sign_in_takes_over_an_account_nobody_verified_so_a_pre_registered_password_stops_working(): void
    {
        // Someone registered victim@example.test with a password they know, before the real owner ever came.
        $account = User::create(['name' => 'Attacker', 'email' => 'victim@example.test', 'password' => 'Attacker-knows-this-1']);
        $this->assertNull($account->email_verified_at);

        $this->googleSignsIn('victim@example.test');
        $this->get(route('google.callback'))->assertRedirect(route('account'))->assertSessionHas('auth_notice');

        $account->refresh();
        $this->assertNotNull($account->email_verified_at);
        $this->assertFalse(Hash::check('Attacker-knows-this-1', $account->password), 'the old password still works');
        $this->assertAuthenticatedAs($account);
        $this->assertSame(1, User::count());
    }

    public function test_google_sign_in_leaves_an_account_whose_email_was_already_verified_alone(): void
    {
        $account = User::create(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'Correct-pass-1']);
        $account->forceFill(['email_verified_at' => now()])->save();

        $this->googleSignsIn('sam@example.test');
        $this->get(route('google.callback'))->assertRedirect(route('account'))->assertSessionMissing('auth_notice');

        $this->assertTrue(Hash::check('Correct-pass-1', $account->fresh()->password));
        $this->assertAuthenticatedAs($account);
    }

    public function test_google_sign_in_still_creates_a_new_verified_account(): void
    {
        $this->googleSignsIn('new@example.test', 'New Person');
        $this->get(route('google.callback'))->assertRedirect(route('account'))->assertSessionMissing('auth_notice');

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('New Person', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }
}
