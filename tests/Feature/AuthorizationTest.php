<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_accessing_dashboards(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        $this->get(route('member.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_is_redirected_to_admin_dashboard_from_home(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('home'));

        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_member_is_redirected_to_member_dashboard_from_home(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->get(route('home'));

        $response->assertRedirect(route('member.dashboard'));
    }

    public function test_admin_can_access_admin_dashboard(): void
    {
        $this->withoutVite();

        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewIs('admin.dashboard');
    }

    public function test_member_can_access_member_dashboard(): void
    {
        $this->withoutVite();

        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->get(route('member.dashboard'));

        $response->assertOk();
        $response->assertViewIs('member.dashboard');
    }

    public function test_member_cannot_access_admin_dashboard(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->get(route('admin.dashboard'));

        $response->assertForbidden();
    }

    public function test_admin_cannot_access_member_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('member.dashboard'));

        $response->assertForbidden();
    }

    public function test_inactive_authenticated_user_is_logged_out_and_redirected_to_login(): void
    {
        $user = User::factory()->admin()->inactive()->create();

        $response = $this->actingAs($user)->get(route('admin.dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
