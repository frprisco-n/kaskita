<?php

namespace Tests\Feature\Admin;

use App\Models\Member;
use App\Models\User;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_cannot_access_member_list_or_detail(): void
    {
        $member = Member::factory()->create();

        $this->get(route('admin.members.index'))
            ->assertRedirect(route('login'));

        $this->get(route('admin.members.show', $member))
            ->assertRedirect(route('login'));
    }

    public function test_member_receives_forbidden_when_accessing_admin_member_pages(): void
    {
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->create();

        $this->actingAs($memberUser)
            ->get(route('admin.members.index'))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->get(route('admin.members.show', $member))
            ->assertForbidden();
    }

    public function test_inactive_admin_is_logged_out_and_redirected_from_member_pages(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $member = Member::factory()->create();

        $listResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.members.index'));

        $listResponse->assertRedirect(route('login'));
        $listResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $detailResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.members.show', $member));

        $detailResponse->assertRedirect(route('login'));
        $detailResponse->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_can_view_member_list(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@kaskita.test',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-000101',
            'membership_status' => 'active',
            'joined_at' => '2026-01-15',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.members.index'));

        $response->assertOk();
        $response->assertViewIs('admin.members.index');
        $response->assertSee('MBR-000101');
        $response->assertSee('Budi Santoso');
        $response->assertSee('budi@kaskita.test');
        $response->assertSee('15 Jan 2026');
        $response->assertSee(route('admin.members.show', $member));
    }

    public function test_admin_can_search_members_by_name_email_and_member_number(): void
    {
        $admin = User::factory()->admin()->create();

        $targetUser = User::factory()->member()->create([
            'name' => 'Siti Rahmawati',
            'email' => 'siti.rahma@kaskita.test',
        ]);
        Member::factory()->for($targetUser)->create([
            'member_number' => 'MBR-889900',
        ]);

        $otherUser = User::factory()->member()->create([
            'name' => 'Andi Wijaya',
            'email' => 'andi@kaskita.test',
        ]);
        Member::factory()->for($otherUser)->create([
            'member_number' => 'MBR-112233',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['search' => 'Siti']))
            ->assertOk()
            ->assertSee('Siti Rahmawati')
            ->assertDontSee('Andi Wijaya');

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['search' => 'siti.rahma@kaskita.test']))
            ->assertOk()
            ->assertSee('Siti Rahmawati')
            ->assertDontSee('Andi Wijaya');

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['search' => 'MBR-889900']))
            ->assertOk()
            ->assertSee('Siti Rahmawati')
            ->assertDontSee('Andi Wijaya');
    }

    public function test_admin_can_filter_members_by_status(): void
    {
        $admin = User::factory()->admin()->create();

        $activeUser = User::factory()->member()->create(['name' => 'Anggota Aktif']);
        Member::factory()->for($activeUser)->create([
            'member_number' => 'MBR-000001',
            'membership_status' => 'active',
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create(['name' => 'Anggota Keluar']);
        Member::factory()->for($inactiveUser)->inactive('2026-05-01')->create([
            'member_number' => 'MBR-000002',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee('Anggota Aktif')
            ->assertDontSee('Anggota Keluar');

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Anggota Keluar')
            ->assertDontSee('Anggota Aktif');

        $this->actingAs($admin)
            ->get(route('admin.members.index', ['status' => 'invalid-status']))
            ->assertOk()
            ->assertSee('Anggota Aktif')
            ->assertSee('Anggota Keluar');
    }

    public function test_member_list_pagination_preserves_search_and_status_query_parameters(): void
    {
        $admin = User::factory()->admin()->create();

        for ($i = 1; $i <= 12; $i++) {
            $number = sprintf('MBR-PG-%02d', $i);
            $user = User::factory()->member()->create([
                'name' => sprintf('Anggota Uji %02d', $i),
            ]);

            Member::factory()->for($user)->create([
                'member_number' => $number,
                'membership_status' => 'active',
            ]);
        }

        $inactiveUser = User::factory()->member()->inactive()->create([
            'name' => 'Anggota Uji Nonaktif',
        ]);
        Member::factory()->for($inactiveUser)->inactive()->create([
            'member_number' => 'MBR-PG-99',
        ]);

        $pageOne = $this->actingAs($admin)->get(route('admin.members.index', [
            'search' => 'Anggota Uji',
            'status' => 'active',
        ]));

        $pageOne->assertOk();
        $pageOne->assertSee('MBR-PG-01');
        $pageOne->assertDontSee('MBR-PG-11');
        $pageOne->assertDontSee('MBR-PG-99');
        $pageOne->assertSee('search=Anggota%20Uji', false);
        $pageOne->assertSee('status=active', false);
        $pageOne->assertSee('page=2', false);

        $pageTwo = $this->actingAs($admin)->get(route('admin.members.index', [
            'search' => 'Anggota Uji',
            'status' => 'active',
            'page' => 2,
        ]));

        $pageTwo->assertOk();
        $pageTwo->assertSee('MBR-PG-11');
        $pageTwo->assertSee('MBR-PG-12');
        $pageTwo->assertDontSee('MBR-PG-01');
        $pageTwo->assertDontSee('MBR-PG-99');
    }

    public function test_member_list_displays_empty_state_when_no_members_match(): void
    {
        $admin = User::factory()->admin()->create();
        Member::factory()->create(['member_number' => 'MBR-000500']);

        $response = $this->actingAs($admin)->get(route('admin.members.index', [
            'search' => 'tidak-ada-kecocokan',
        ]));

        $response->assertOk();
        $response->assertSee('Tidak ada data anggota yang ditemukan.');
    }

    public function test_member_list_safely_falls_back_to_defaults_for_non_string_query_parameters(): void
    {
        $admin = User::factory()->admin()->create();

        $activeUser = User::factory()->member()->create(['name' => 'Anggota Pertama']);
        Member::factory()->for($activeUser)->create([
            'member_number' => 'MBR-900001',
            'membership_status' => 'active',
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create(['name' => 'Anggota Kedua']);
        Member::factory()->for($inactiveUser)->inactive('2026-06-01')->create([
            'member_number' => 'MBR-900002',
        ]);

        $searchArrayResponse = $this->actingAs($admin)
            ->get(route('admin.members.index').'?search[]=foo');

        $searchArrayResponse->assertOk();
        $searchArrayResponse->assertViewHas('search', '');
        $searchArrayResponse->assertViewHas('status', 'all');
        $searchArrayResponse->assertSee('Anggota Pertama');
        $searchArrayResponse->assertSee('Anggota Kedua');

        $statusArrayResponse = $this->actingAs($admin)
            ->get(route('admin.members.index').'?status[]=active');

        $statusArrayResponse->assertOk();
        $statusArrayResponse->assertViewHas('search', '');
        $statusArrayResponse->assertViewHas('status', 'all');
        $statusArrayResponse->assertSee('Anggota Pertama');
        $statusArrayResponse->assertSee('Anggota Kedua');
    }

    public function test_active_member_detail_does_not_display_left_date_when_null(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Raka Pratama',
            'email' => 'raka@kaskita.test',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-777002',
            'membership_status' => 'active',
            'joined_at' => '2026-02-14',
            'left_at' => null,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.members.show', $member));

        $response->assertOk();
        $response->assertViewIs('admin.members.show');
        $response->assertSee('MBR-777002');
        $response->assertSee('Raka Pratama');
        $response->assertSee('raka@kaskita.test');
        $response->assertSee('14 Feb 2026');
        $response->assertDontSee('Tanggal Keluar');
    }

    public function test_admin_can_view_member_detail_without_exposing_sensitive_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->inactive()->create([
            'name' => 'Dewi Lestari',
            'email' => 'dewi@kaskita.test',
            'password' => 'secret-member-password',
            'remember_token' => 'SENSITIVE_TOKEN_12345',
        ]);
        $member = Member::factory()->for($memberUser)->inactive('2026-08-20')->create([
            'member_number' => 'MBR-777001',
            'joined_at' => '2025-03-10',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.members.show', $member));

        $response->assertOk();
        $response->assertViewIs('admin.members.show');
        $response->assertSee('MBR-777001');
        $response->assertSee('Dewi Lestari');
        $response->assertSee('dewi@kaskita.test');
        $response->assertSee('Tidak Aktif');
        $response->assertSee('Nonaktif');
        $response->assertSee('10 Mar 2025');
        $response->assertSee('20 Aug 2026');

        $response->assertDontSee('secret-member-password');
        $response->assertDontSee($memberUser->password);
        $response->assertDontSee('SENSITIVE_TOKEN_12345');
    }

    public function test_nonexistent_member_detail_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.members.show', ['member' => 999999]))
            ->assertNotFound();
    }

    public function test_guest_cannot_access_create_member_page_or_store_member(): void
    {
        $this->get(route('admin.members.create'))
            ->assertRedirect(route('login'));

        $this->post(route('admin.members.store'), [
            'name' => 'Anggota Baru',
            'email' => 'baru@kaskita.test',
            'member_number' => 'MBR-NEW-01',
            'joined_at' => now()->toDateString(),
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_member_cannot_access_create_member_page_or_store_member(): void
    {
        $memberUser = User::factory()->member()->create();

        $this->actingAs($memberUser)
            ->get(route('admin.members.create'))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->post(route('admin.members.store'), [
                'name' => 'Anggota Baru',
                'email' => 'baru@kaskita.test',
                'member_number' => 'MBR-NEW-01',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_inactive_admin_cannot_access_create_member_page_or_store_member(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $createResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.members.create'));

        $createResponse->assertRedirect(route('login'));
        $createResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $storeResponse = $this->actingAs($inactiveAdmin)
            ->post(route('admin.members.store'), [
                'name' => 'Anggota Baru',
                'email' => 'baru@kaskita.test',
                'member_number' => 'MBR-NEW-01',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $storeResponse->assertRedirect(route('login'));
        $storeResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_admin_can_view_create_member_page(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.members.create'));

        $response->assertOk();
        $response->assertViewIs('admin.members.create');
        $response->assertSee('Tambah Anggota');
    }

    public function test_admin_can_create_member_with_linked_user_account_and_member_can_log_in(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.members.store'), [
            'name' => '  Nadia Kusuma  ',
            'email' => '  Nadia.Kusuma@KasKita.Test  ',
            'member_number' => '  MBR-2026-001  ',
            'joined_at' => '2026-01-10',
            'password' => 'SecretPass123',
            'password_confirmation' => 'SecretPass123',
        ]);

        $user = User::where('email', 'nadia.kusuma@kaskita.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('Nadia Kusuma', $user->name);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotSame('SecretPass123', $user->password);
        $this->assertTrue(Hash::check('SecretPass123', $user->password));

        $member = $user->member;
        $this->assertNotNull($member);
        $this->assertSame($user->id, $member->user_id);
        $this->assertSame('MBR-2026-001', $member->member_number);
        $this->assertSame('active', $member->membership_status);
        $this->assertSame('2026-01-10', $member->joined_at->toDateString());
        $this->assertNull($member->left_at);

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Anggota baru berhasil ditambahkan.');

        $this->actingAs($admin)->post(route('logout'));

        $loginResponse = $this->post(route('login.store'), [
            'email' => 'nadia.kusuma@kaskita.test',
            'password' => 'SecretPass123',
        ]);

        $loginResponse->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_create_member_ignores_role_and_is_active_fields_in_request(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.members.store'), [
            'name' => 'Fajar Nugroho',
            'email' => 'fajar@kaskita.test',
            'member_number' => 'MBR-2026-002',
            'joined_at' => now()->toDateString(),
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
            'is_active' => false,
        ]);

        $user = User::where('email', 'fajar@kaskita.test')->firstOrFail();
        $member = $user->member;

        $response->assertRedirect(route('admin.members.show', $member));
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_create_member_rejects_duplicate_email(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->member()->create([
            'email' => 'existing@kaskita.test',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => 'Duplikat Email',
                'email' => 'EXISTING@KASKITA.TEST',
                'member_number' => 'MBR-2026-003',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $response->assertRedirect(route('admin.members.create'));
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_create_member_rejects_duplicate_member_number(): void
    {
        $admin = User::factory()->admin()->create();
        Member::factory()->create([
            'member_number' => 'MBR-DUP-001',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => 'Duplikat Nomor',
                'email' => 'unik@kaskita.test',
                'member_number' => 'MBR-DUP-001',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $response->assertRedirect(route('admin.members.create'));
        $response->assertSessionHasErrors('member_number');
        $this->assertDatabaseMissing('users', ['email' => 'unik@kaskita.test']);
        $this->assertDatabaseCount('members', 1);
    }

    public function test_create_member_rejects_mismatched_password_confirmation(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => 'Password Beda',
                'email' => 'beda@kaskita.test',
                'member_number' => 'MBR-2026-004',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password999',
            ]);

        $response->assertRedirect(route('admin.members.create'));
        $response->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'beda@kaskita.test']);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_create_member_rejects_future_joined_at_date(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => 'Tanggal Masa Depan',
                'email' => 'future@kaskita.test',
                'member_number' => 'MBR-2026-005',
                'joined_at' => now()->addDay()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $response->assertRedirect(route('admin.members.create'));
        $response->assertSessionHasErrors('joined_at');
        $this->assertDatabaseMissing('users', ['email' => 'future@kaskita.test']);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_create_member_rejects_empty_invalid_and_non_string_inputs_without_creating_partial_records(): void
    {
        $admin = User::factory()->admin()->create();

        $emptyResponse = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), []);

        $emptyResponse->assertRedirect(route('admin.members.create'));
        $emptyResponse->assertSessionHasErrors([
            'name',
            'email',
            'member_number',
            'joined_at',
            'password',
        ]);

        $invalidResponse = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => ['array-name'],
                'email' => ['array@kaskita.test'],
                'member_number' => ['MBR-ARRAY'],
                'joined_at' => ['2026-01-01'],
                'password' => ['password123'],
                'password_confirmation' => ['password123'],
            ]);

        $invalidResponse->assertRedirect(route('admin.members.create'));
        $invalidResponse->assertSessionHasErrors([
            'name',
            'email',
            'member_number',
            'joined_at',
            'password',
        ]);

        $tooLongResponse = $this->actingAs($admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), [
                'name' => 'Anggota Panjang',
                'email' => 'bukan-email',
                'member_number' => str_repeat('A', 31),
                'joined_at' => 'bukan-tanggal',
                'password' => 'short',
                'password_confirmation' => 'short',
            ]);

        $tooLongResponse->assertRedirect(route('admin.members.create'));
        $tooLongResponse->assertSessionHasErrors([
            'email',
            'member_number',
            'joined_at',
            'password',
        ]);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_member_creation_failure_rolls_back_created_user(): void
    {
        $admin = User::factory()->admin()->create();
        $originalDispatcher = Member::getEventDispatcher();

        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $creatingEvent = 'eloquent.creating: '.Member::class;
        $originalCreatingListeners = $originalDispatcher->getRawListeners()[$creatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Member::setEventDispatcher($isolatedDispatcher);

        Member::creating(function (): void {
            throw new RuntimeException('Simulated member creation failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)->post(route('admin.members.store'), [
                'name' => 'Rollback Test',
                'email' => 'rollback@kaskita.test',
                'member_number' => 'MBR-ROLLBACK-01',
                'joined_at' => now()->toDateString(),
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated member creation failure.', $exception->getMessage());
        } finally {
            Member::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Member::getEventDispatcher());
        $this->assertSame(
            $originalCreatingListeners,
            $originalDispatcher->getRawListeners()[$creatingEvent] ?? []
        );

        $this->assertDatabaseMissing('users', ['email' => 'rollback@kaskita.test']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
    }
}
