<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The reseller sign-in page must never refuse a password the server would accept, and every attempt
 * must end in a visible sentence: the button posts JSON to /api/login whatever the password length is.
 */
final class ResellerLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon']);
        \App\Services\Platform\PlatformSettings::flush();
    }

    private function reseller(string $email, string $hash): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Eva Julius', 'email' => $email, 'phone' => '+254700000001', 'role' => 'reseller',
            'password' => $hash, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function formMarkup(string $html): string
    {
        self::assertSame(1, preg_match('/<form id="authForm".*?<\/form>/s', $html, $m), 'the sign-in form is present');
        return $m[0];
    }

    public function test_the_sign_in_form_carries_no_browser_side_password_floor(): void
    {
        $html = $this->get('/login')->assertStatus(200)->getContent();
        $form = $this->formMarkup($html);

        // novalidate: the submit handler always runs, so a rejected field is explained on the page instead of
        // the click being swallowed by the browser; method="post": a scriptless submit cannot put the password in the URL.
        self::assertStringContainsString('<form id="authForm" method="post" novalidate>', $form);
        self::assertSame(1, preg_match('/<input id="password"[^>]*>/', $form, $input), 'the password field is present');
        self::assertStringNotContainsString('minlength', $input[0]);
        self::assertStringContainsString('maxlength="200"', $input[0]);
        self::assertStringContainsString('<button type="submit" id="submitBtn">', $form);
        self::assertStringContainsString('<noscript>', $form);
        self::assertStringContainsString("form.addEventListener('submit'", $html);
    }

    public function test_the_sign_up_form_keeps_its_twelve_character_floor(): void
    {
        $form = $this->formMarkup($this->get('/register')->assertStatus(200)->getContent());
        self::assertSame(1, preg_match('/<input id="password"[^>]*minlength="12"[^>]*>/', $form));
        self::assertSame(1, preg_match('/<input id="password_confirmation"[^>]*minlength="12"[^>]*>/', $form));
    }

    public function test_a_reseller_with_a_short_password_can_sign_in(): void
    {
        $this->reseller('short@netbill.test', Hash::make('wifi2026'));   // eight characters
        $this->postJson('/api/login', ['email' => 'short@netbill.test', 'password' => 'wifi2026'])
            ->assertStatus(200)
            ->assertJson(['redirect' => '/dashboard'])
            ->assertJsonStructure(['token']);
    }

    public function test_a_reseller_with_a_password_hashed_by_another_algorithm_can_sign_in(): void
    {
        $id = $this->reseller('bcrypt@netbill.test', password_hash('correct-horse-battery', PASSWORD_BCRYPT));
        $this->postJson('/api/login', ['email' => 'bcrypt@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)
            ->assertJson(['redirect' => '/dashboard'])
            ->assertJsonStructure(['token']);
        // … and the stored hash is replaced by the configured algorithm on the way in.
        self::assertStringStartsWith('$argon2i$', (string) DB::table('users')->where('id', $id)->value('password'));
    }

    public function test_a_wrong_password_answers_with_a_sentence_the_page_shows(): void
    {
        $this->reseller('eva@netbill.test', Hash::make('correct-horse-battery'));
        $this->postJson('/api/login', ['email' => 'eva@netbill.test', 'password' => 'not-the-password'])
            ->assertStatus(401)
            ->assertJson(['message' => 'Invalid email or password']);
    }
}
