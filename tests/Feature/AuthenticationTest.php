<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_can_access_login_page(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertViewIs('auth.login');
        $response->assertSee('KasKita');
        $response->assertSee('Masuk');
        $response->assertSee('name="email"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="remember"', false);
        $response->assertSee('type="button"', false);
    }

    public function test_guest_is_redirected_to_login_when_accessing_home(): void
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('login'));
    }

    public function test_active_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'password' => 'password',
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_incorrect_password(): void
    {
        $user = User::factory()->create([
            'password' => 'password',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create([
            'password' => 'password',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_authenticated_admin_and_member_hitting_root_redirect_to_home(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create();

        $this->actingAs($admin)
            ->get('/')
            ->assertRedirect(route('home'));

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($member)
            ->get('/')
            ->assertRedirect(route('home'));

        $this->actingAs($member)
            ->get(route('home'))
            ->assertRedirect(route('member.dashboard'));
    }

    public function test_login_with_remember_me_sets_remember_token(): void
    {
        $user = User::factory()->member()->create([
            'password' => 'password',
            'remember_token' => null,
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertNotNull($user->remember_token);
        $this->assertNotSame('', $user->remember_token);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $email = 'rate-limit-isolated@kaskita.test';
        $ip = '127.0.0.1';
        $throttleKey = Str::transliterate(Str::lower($email).'|'.$ip);
        $middlewareThrottleKey = md5('login'.$throttleKey);

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($middlewareThrottleKey);

        try {
            $user = User::factory()->member()->create([
                'email' => $email,
                'password' => 'valid-secret-password',
            ]);

            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $this->withServerVariables(['REMOTE_ADDR' => $ip])
                    ->from(route('login'))
                    ->post(route('login.store'), [
                        'email' => $user->email,
                        'password' => 'wrong-password',
                    ])
                    ->assertRedirect(route('login'))
                    ->assertSessionHasErrors('email');
                $this->assertGuest();
            }

            $sixthResponse = $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->from(route('login'))
                ->post(route('login.store'), [
                    'email' => $user->email,
                    'password' => 'valid-secret-password',
                ]);

            $sixthResponse->assertStatus(429);
            $this->assertGuest();
        } finally {
            RateLimiter::clear($throttleKey);
            RateLimiter::clear($middlewareThrottleKey);
        }
    }
}
