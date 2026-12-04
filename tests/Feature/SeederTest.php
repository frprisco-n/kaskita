<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestMemberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_seeder_creates_active_admin_user(): void
    {
        config()->set('kaskita.seed_admin_password', 'secret-admin-pass');

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseCount('users', 1);

        $user = User::where('email', 'admin@kaskita.test')->first();

        $this->assertNotNull($user);
        $this->assertSame('KasKita Admin', $user->name);
        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-admin-pass', $user->password));
    }

    public function test_admin_user_seeder_is_idempotent_and_restores_role_and_active_status(): void
    {
        config()->set('kaskita.seed_admin_password', 'secret-admin-pass');

        $this->seed(AdminUserSeeder::class);

        $user = User::where('email', 'admin@kaskita.test')->firstOrFail();
        $user->forceFill([
            'role' => 'member',
            'is_active' => false,
        ])->save();

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseCount('users', 1);

        $user->refresh();

        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-admin-pass', $user->password));
    }

    public function test_admin_user_seeder_throws_exception_when_password_is_missing(): void
    {
        config()->set('kaskita.seed_admin_password', null);

        try {
            $this->seed(AdminUserSeeder::class);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('KASKITA_ADMIN_PASSWORD is not configured.', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_test_member_seeder_creates_active_member_user_and_member_record(): void
    {
        config()->set('kaskita.seed_test_member_password', 'secret-member-pass');

        $this->seed(TestMemberSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 1);

        $user = User::where('email', 'member@kaskita.test')->first();

        $this->assertNotNull($user);
        $this->assertSame('Test Member', $user->name);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-member-pass', $user->password));

        $member = $user->member;

        $this->assertNotNull($member);
        $this->assertSame($user->id, $member->user_id);
        $this->assertSame('TEST-001', $member->member_number);
        $this->assertSame('active', $member->membership_status);
        $this->assertNotNull($member->joined_at);
        $this->assertNull($member->left_at);
    }

    public function test_test_member_seeder_is_idempotent_and_restores_user_and_member_state(): void
    {
        config()->set('kaskita.seed_test_member_password', 'secret-member-pass');

        $this->seed(TestMemberSeeder::class);

        $user = User::where('email', 'member@kaskita.test')->firstOrFail();
        $user->forceFill([
            'role' => 'admin',
            'is_active' => false,
        ])->save();

        $member = Member::where('user_id', $user->id)->firstOrFail();
        $member->update([
            'membership_status' => 'inactive',
        ]);

        $this->seed(TestMemberSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 1);

        $user->refresh();
        $member->refresh();

        $this->assertSame('member', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame('TEST-001', $member->member_number);
        $this->assertSame('active', $member->membership_status);
        $this->assertNull($member->left_at);
    }

    public function test_test_member_seeder_throws_exception_when_password_is_missing(): void
    {
        config()->set('kaskita.seed_test_member_password', null);

        try {
            $this->seed(TestMemberSeeder::class);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('KASKITA_TEST_MEMBER_PASSWORD is not configured.', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_database_seeder_runs_only_admin_user_seeder_without_dummy_accounts(): void
    {
        config()->set('kaskita.seed_admin_password', 'secret-admin-pass');
        config()->set('kaskita.seed_test_member_password', 'secret-member-pass');

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'member@kaskita.test']);

        $admin = User::where('email', 'admin@kaskita.test')->first();

        $this->assertNotNull($admin);
        $this->assertSame('KasKita Admin', $admin->name);
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('secret-admin-pass', $admin->password));
    }

    public function test_database_seeder_throws_exception_when_admin_password_is_missing(): void
    {
        config()->set('kaskita.seed_admin_password', null);

        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('KASKITA_ADMIN_PASSWORD is not configured.', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('members', 0);
    }
}
