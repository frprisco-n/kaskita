<?php

namespace Tests\Feature\Admin;

use App\Models\Member;
use App\Models\User;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_guest_cannot_access_edit_member_page_or_update_member(): void
    {
        $member = Member::factory()->create();

        $this->get(route('admin.members.edit', $member))
            ->assertRedirect(route('login'));

        $this->put(route('admin.members.update', $member), [
            'name' => 'Diubah Guest',
            'email' => 'guest-edit@kaskita.test',
            'member_number' => 'MBR-GUEST-01',
            'joined_at' => now()->toDateString(),
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('users', ['email' => 'guest-edit@kaskita.test']);
    }

    public function test_member_cannot_access_edit_member_page_or_update_member(): void
    {
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->create();

        $this->actingAs($memberUser)
            ->get(route('admin.members.edit', $member))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->put(route('admin.members.update', $member), [
                'name' => 'Diubah Member',
                'email' => 'member-edit@kaskita.test',
                'member_number' => 'MBR-MEMBER-01',
                'joined_at' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'member-edit@kaskita.test']);
    }

    public function test_inactive_admin_cannot_access_edit_member_page_or_update_member(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $member = Member::factory()->create();

        $editResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.members.edit', $member));

        $editResponse->assertRedirect(route('login'));
        $editResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $updateResponse = $this->actingAs($inactiveAdmin)
            ->put(route('admin.members.update', $member), [
                'name' => 'Diubah Admin Nonaktif',
                'email' => 'inactive-admin-edit@kaskita.test',
                'member_number' => 'MBR-INACTIVE-01',
                'joined_at' => now()->toDateString(),
            ]);

        $updateResponse->assertRedirect(route('login'));
        $updateResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseMissing('users', ['email' => 'inactive-admin-edit@kaskita.test']);
    }

    public function test_admin_can_view_edit_member_page_without_exposing_sensitive_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Citra Kirana',
            'email' => 'citra@kaskita.test',
            'password' => 'existing-secret-pass',
            'remember_token' => 'SENSITIVE_EDIT_TOKEN_999',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-EDIT-001',
            'joined_at' => '2026-01-20',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.members.edit', $member));

        $response->assertOk();
        $response->assertViewIs('admin.members.edit');
        $response->assertSee('Edit Anggota');
        $response->assertSee('Citra Kirana');
        $response->assertSee('citra@kaskita.test');
        $response->assertSee('MBR-EDIT-001');
        $response->assertSee('2026-01-20');

        $response->assertDontSee('existing-secret-pass');
        $response->assertDontSee($memberUser->password);
        $response->assertDontSee('SENSITIVE_EDIT_TOKEN_999');
    }

    public function test_nonexistent_member_edit_and_update_return_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.members.edit', ['member' => 999999]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(route('admin.members.update', ['member' => 999999]), [
                'name' => 'Tidak Ada',
                'email' => 'missing@kaskita.test',
                'member_number' => 'MBR-MISSING-01',
                'joined_at' => now()->toDateString(),
            ])
            ->assertNotFound();
    }

    public function test_admin_can_update_member_without_changing_password(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Nama Lama',
            'email' => 'lama@kaskita.test',
            'password' => 'OriginalPass123',
        ]);
        $originalPasswordHash = $memberUser->password;

        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-OLD-001',
            'joined_at' => '2025-11-01',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.members.update', $member), [
            'name' => '  Nama Baru  ',
            'email' => '  Baru.Updated@KasKita.Test  ',
            'member_number' => '  MBR-NEW-001  ',
            'joined_at' => '2026-02-10',
            'password' => '',
            'password_confirmation' => '',
        ]);

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Data anggota berhasil diperbarui.');

        $member->refresh();
        $memberUser->refresh();

        $this->assertSame('Nama Baru', $memberUser->name);
        $this->assertSame('baru.updated@kaskita.test', $memberUser->email);
        $this->assertSame($originalPasswordHash, $memberUser->password);
        $this->assertTrue(Hash::check('OriginalPass123', $memberUser->password));
        $this->assertSame('MBR-NEW-001', $member->member_number);
        $this->assertSame('2026-02-10', $member->joined_at->toDateString());
    }

    public function test_admin_can_update_member_keeping_same_email_and_member_number(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Rina Susanti',
            'email' => 'rina@kaskita.test',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-SAME-001',
            'joined_at' => '2026-01-05',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.members.update', $member), [
            'name' => 'Rina Susanti Updated',
            'email' => 'RINA@KASKITA.TEST',
            'member_number' => 'MBR-SAME-001',
            'joined_at' => '2026-01-06',
        ]);

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Data anggota berhasil diperbarui.');

        $memberUser->refresh();
        $member->refresh();

        $this->assertSame('Rina Susanti Updated', $memberUser->name);
        $this->assertSame('rina@kaskita.test', $memberUser->email);
        $this->assertSame('MBR-SAME-001', $member->member_number);
        $this->assertSame('2026-01-06', $member->joined_at->toDateString());
    }

    public function test_admin_can_update_member_password_optionally_and_member_can_log_in_with_new_password(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Bagas Saputra',
            'email' => 'bagas@kaskita.test',
            'password' => 'OldPassword123',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-PWD-001',
            'joined_at' => '2026-01-12',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.members.update', $member), [
            'name' => 'Bagas Saputra',
            'email' => 'bagas@kaskita.test',
            'member_number' => 'MBR-PWD-001',
            'joined_at' => '2026-01-12',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ]);

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Data anggota berhasil diperbarui.');

        $memberUser->refresh();
        $this->assertNotSame('NewPassword456', $memberUser->password);
        $this->assertTrue(Hash::check('NewPassword456', $memberUser->password));
        $this->assertFalse(Hash::check('OldPassword123', $memberUser->password));

        $this->actingAs($admin)->post(route('logout'));

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'bagas@kaskita.test',
                'password' => 'OldPassword123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'bagas@kaskita.test',
            'password' => 'NewPassword456',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($memberUser);
    }

    public function test_update_member_rejects_duplicate_email_and_member_number_of_other_records(): void
    {
        $admin = User::factory()->admin()->create();

        $otherUser = User::factory()->member()->create([
            'email' => 'other@kaskita.test',
        ]);
        Member::factory()->for($otherUser)->create([
            'member_number' => 'MBR-OTHER-001',
        ]);

        $targetUser = User::factory()->member()->create([
            'name' => 'Target Member',
            'email' => 'target@kaskita.test',
        ]);
        $targetMember = Member::factory()->for($targetUser)->create([
            'member_number' => 'MBR-TARGET-001',
            'joined_at' => '2026-01-15',
        ]);

        $duplicateEmailResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $targetMember))
            ->put(route('admin.members.update', $targetMember), [
                'name' => 'Target Changed',
                'email' => 'OTHER@KASKITA.TEST',
                'member_number' => 'MBR-TARGET-001',
                'joined_at' => '2026-01-15',
            ]);

        $duplicateEmailResponse->assertRedirect(route('admin.members.edit', $targetMember));
        $duplicateEmailResponse->assertSessionHasErrors('email');

        $duplicateNumberResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $targetMember))
            ->put(route('admin.members.update', $targetMember), [
                'name' => 'Target Changed',
                'email' => 'target@kaskita.test',
                'member_number' => 'MBR-OTHER-001',
                'joined_at' => '2026-01-15',
            ]);

        $duplicateNumberResponse->assertRedirect(route('admin.members.edit', $targetMember));
        $duplicateNumberResponse->assertSessionHasErrors('member_number');

        $targetUser->refresh();
        $targetMember->refresh();
        $this->assertSame('Target Member', $targetUser->name);
        $this->assertSame('target@kaskita.test', $targetUser->email);
        $this->assertSame('MBR-TARGET-001', $targetMember->member_number);
    }

    public function test_update_member_rejects_invalid_optional_password_and_blank_password_with_confirmation(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'password' => 'KeepThisPass123',
        ]);
        $originalHash = $memberUser->password;
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-PWVAL-001',
            'joined_at' => '2026-01-15',
        ]);

        $blankWithConfirmation = $this->actingAs($admin)
            ->from(route('admin.members.edit', $member))
            ->put(route('admin.members.update', $member), [
                'name' => $memberUser->name,
                'email' => $memberUser->email,
                'member_number' => 'MBR-PWVAL-001',
                'joined_at' => '2026-01-15',
                'password' => '',
                'password_confirmation' => 'SomeConfirm123',
            ]);

        $blankWithConfirmation->assertRedirect(route('admin.members.edit', $member));
        $blankWithConfirmation->assertSessionHasErrors('password');

        $mismatchResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $member))
            ->put(route('admin.members.update', $member), [
                'name' => $memberUser->name,
                'email' => $memberUser->email,
                'member_number' => 'MBR-PWVAL-001',
                'joined_at' => '2026-01-15',
                'password' => 'NewPassword123',
                'password_confirmation' => 'DifferentPass999',
            ]);

        $mismatchResponse->assertRedirect(route('admin.members.edit', $member));
        $mismatchResponse->assertSessionHasErrors('password');

        $shortPasswordResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $member))
            ->put(route('admin.members.update', $member), [
                'name' => $memberUser->name,
                'email' => $memberUser->email,
                'member_number' => 'MBR-PWVAL-001',
                'joined_at' => '2026-01-15',
                'password' => 'short',
                'password_confirmation' => 'short',
            ]);

        $shortPasswordResponse->assertRedirect(route('admin.members.edit', $member));
        $shortPasswordResponse->assertSessionHasErrors('password');

        $memberUser->refresh();
        $this->assertSame($originalHash, $memberUser->password);
    }

    public function test_update_member_validates_joined_at_against_today_and_left_at(): void
    {
        $admin = User::factory()->admin()->create();

        $activeMember = Member::factory()->create([
            'joined_at' => '2026-01-10',
            'left_at' => null,
        ]);

        $futureResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $activeMember))
            ->put(route('admin.members.update', $activeMember), [
                'name' => $activeMember->user->name,
                'email' => $activeMember->user->email,
                'member_number' => $activeMember->member_number,
                'joined_at' => now()->addDay()->toDateString(),
            ]);

        $futureResponse->assertRedirect(route('admin.members.edit', $activeMember));
        $futureResponse->assertSessionHasErrors('joined_at');

        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-03-01')->create([
            'joined_at' => '2025-12-01',
        ]);

        $afterLeftAtResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $inactiveMember))
            ->put(route('admin.members.update', $inactiveMember), [
                'name' => $inactiveUser->name,
                'email' => $inactiveUser->email,
                'member_number' => $inactiveMember->member_number,
                'joined_at' => '2026-03-02',
            ]);

        $afterLeftAtResponse->assertRedirect(route('admin.members.edit', $inactiveMember));
        $afterLeftAtResponse->assertSessionHasErrors('joined_at');

        $onLeftAtResponse = $this->actingAs($admin)
            ->put(route('admin.members.update', $inactiveMember), [
                'name' => $inactiveUser->name,
                'email' => $inactiveUser->email,
                'member_number' => $inactiveMember->member_number,
                'joined_at' => '2026-03-01',
            ]);

        $onLeftAtResponse->assertRedirect(route('admin.members.show', $inactiveMember));
        $inactiveMember->refresh();
        $this->assertSame('2026-03-01', $inactiveMember->joined_at->toDateString());
        $this->assertSame('2026-03-01', $inactiveMember->left_at->toDateString());
    }

    public function test_update_member_rejects_empty_invalid_and_non_string_inputs(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create([
            'member_number' => 'MBR-VAL-001',
            'joined_at' => '2026-01-10',
        ]);
        $originalName = $member->user->name;

        $emptyResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $member))
            ->put(route('admin.members.update', $member), []);

        $emptyResponse->assertRedirect(route('admin.members.edit', $member));
        $emptyResponse->assertSessionHasErrors(['name', 'email', 'member_number', 'joined_at']);

        $arrayResponse = $this->actingAs($admin)
            ->from(route('admin.members.edit', $member))
            ->put(route('admin.members.update', $member), [
                'name' => ['array-name'],
                'email' => ['array@kaskita.test'],
                'member_number' => ['MBR-ARR'],
                'joined_at' => ['2026-01-10'],
                'password' => ['password123'],
                'password_confirmation' => ['password123'],
            ]);

        $arrayResponse->assertRedirect(route('admin.members.edit', $member));
        $arrayResponse->assertSessionHasErrors(['name', 'email', 'member_number', 'joined_at', 'password']);

        $member->refresh();
        $this->assertSame($originalName, $member->user->name);
        $this->assertSame('MBR-VAL-001', $member->member_number);
    }

    public function test_update_member_ignores_role_status_and_left_at_and_delete_is_not_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Hendra Wijaya',
            'email' => 'hendra@kaskita.test',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-SEC-001',
            'membership_status' => 'active',
            'joined_at' => '2026-01-10',
            'left_at' => null,
        ]);

        $response = $this->actingAs($admin)->put(route('admin.members.update', $member), [
            'name' => 'Hendra Wijaya Edited',
            'email' => 'hendra@kaskita.test',
            'member_number' => 'MBR-SEC-001',
            'joined_at' => '2026-01-10',
            'role' => 'admin',
            'is_active' => false,
            'membership_status' => 'inactive',
            'left_at' => '2026-02-01',
        ]);

        $response->assertRedirect(route('admin.members.show', $member));

        $memberUser->refresh();
        $member->refresh();

        $this->assertSame('Hendra Wijaya Edited', $memberUser->name);
        $this->assertSame('member', $memberUser->role);
        $this->assertTrue($memberUser->is_active);
        $this->assertSame('active', $member->membership_status);
        $this->assertNull($member->left_at);

        $this->actingAs($admin)
            ->delete(route('admin.members.show', $member))
            ->assertStatus(405);

        $this->assertDatabaseHas('members', ['id' => $member->id]);
        $this->assertDatabaseHas('users', ['id' => $memberUser->id]);
    }

    public function test_member_update_failure_rolls_back_user_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'name' => 'Nama Sebelum Rollback',
            'email' => 'before-rollback@kaskita.test',
            'password' => 'BeforePass123',
        ]);
        $originalPasswordHash = $memberUser->password;

        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-RB-OLD',
            'joined_at' => '2026-01-10',
        ]);

        $originalDispatcher = Member::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $updatingEvent = 'eloquent.updating: '.Member::class;
        $originalUpdatingListeners = $originalDispatcher->getRawListeners()[$updatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Member::setEventDispatcher($isolatedDispatcher);

        Member::updating(function (): void {
            throw new RuntimeException('Simulated member update failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)->put(route('admin.members.update', $member), [
                'name' => 'Nama Setelah Gagal',
                'email' => 'after-rollback@kaskita.test',
                'member_number' => 'MBR-RB-NEW',
                'joined_at' => '2026-02-10',
                'password' => 'NewPassAfterFail123',
                'password_confirmation' => 'NewPassAfterFail123',
            ]);

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated member update failure.', $exception->getMessage());
        } finally {
            Member::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Member::getEventDispatcher());
        $this->assertSame(
            $originalUpdatingListeners,
            $originalDispatcher->getRawListeners()[$updatingEvent] ?? []
        );

        $memberUser->refresh();
        $member->refresh();

        $this->assertSame('Nama Sebelum Rollback', $memberUser->name);
        $this->assertSame('before-rollback@kaskita.test', $memberUser->email);
        $this->assertSame($originalPasswordHash, $memberUser->password);
        $this->assertSame('MBR-RB-OLD', $member->member_number);
        $this->assertSame('2026-01-10', $member->joined_at->toDateString());
    }

    public function test_guest_cannot_deactivate_or_activate_member(): void
    {
        $activeMember = Member::factory()->create();
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create();

        $this->patch(route('admin.members.deactivate', $activeMember))
            ->assertRedirect(route('login'));

        $this->patch(route('admin.members.activate', $inactiveMember))
            ->assertRedirect(route('login'));

        $activeMember->refresh();
        $inactiveMember->refresh();

        $this->assertSame('active', $activeMember->membership_status);
        $this->assertTrue($activeMember->user->is_active);
        $this->assertSame('inactive', $inactiveMember->membership_status);
        $this->assertFalse($inactiveMember->user->is_active);
    }

    public function test_member_cannot_deactivate_or_activate_own_or_other_member_account(): void
    {
        $ownUser = User::factory()->member()->create();
        $ownMember = Member::factory()->for($ownUser)->create();

        $otherInactiveUser = User::factory()->member()->inactive()->create();
        $otherInactiveMember = Member::factory()->for($otherInactiveUser)->inactive('2026-04-01')->create();

        $this->actingAs($ownUser)
            ->patch(route('admin.members.deactivate', $ownMember))
            ->assertForbidden();

        $this->actingAs($ownUser)
            ->patch(route('admin.members.activate', $otherInactiveMember))
            ->assertForbidden();

        $ownMember->refresh();
        $ownUser->refresh();
        $otherInactiveMember->refresh();
        $otherInactiveUser->refresh();

        $this->assertSame('active', $ownMember->membership_status);
        $this->assertTrue($ownUser->is_active);
        $this->assertSame('inactive', $otherInactiveMember->membership_status);
        $this->assertFalse($otherInactiveUser->is_active);
    }

    public function test_inactive_admin_cannot_deactivate_or_activate_member(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $activeMember = Member::factory()->create();
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create();

        $deactivateResponse = $this->actingAs($inactiveAdmin)
            ->patch(route('admin.members.deactivate', $activeMember));

        $deactivateResponse->assertRedirect(route('login'));
        $deactivateResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $activateResponse = $this->actingAs($inactiveAdmin)
            ->patch(route('admin.members.activate', $inactiveMember));

        $activateResponse->assertRedirect(route('login'));
        $activateResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertSame('active', $activeMember->fresh()->membership_status);
        $this->assertSame('inactive', $inactiveMember->fresh()->membership_status);
    }

    public function test_nonexistent_member_deactivate_and_activate_return_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.members.deactivate', ['member' => 999999]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->patch(route('admin.members.activate', ['member' => 999999]))
            ->assertNotFound();
    }

    public function test_admin_cannot_deactivate_or_activate_member_linked_to_non_member_user(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create([
            'remember_token' => 'ADMIN_REMEMBER_TOKEN',
        ]);
        $adminMemberRecord = Member::factory()->for($otherAdmin)->create([
            'membership_status' => 'active',
            'left_at' => null,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.members.deactivate', $adminMemberRecord))
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('admin.members.activate', $adminMemberRecord))
            ->assertForbidden();

        $otherAdmin->refresh();
        $adminMemberRecord->refresh();

        $this->assertTrue($otherAdmin->is_active);
        $this->assertSame('ADMIN_REMEMBER_TOKEN', $otherAdmin->remember_token);
        $this->assertSame('active', $adminMemberRecord->membership_status);
        $this->assertNull($adminMemberRecord->left_at);
    }

    public function test_admin_can_deactivate_member_and_block_login_and_existing_session(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create([
            'email' => 'deaktif@kaskita.test',
            'password' => 'MemberPass123',
            'remember_token' => 'EXISTING_REMEMBER_TOKEN',
        ]);
        $member = Member::factory()->for($memberUser)->create([
            'membership_status' => 'active',
            'joined_at' => '2026-01-10',
            'left_at' => null,
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.members.deactivate', $member));

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Anggota berhasil dinonaktifkan.');

        $member->refresh();
        $memberUser->refresh();

        $this->assertSame('inactive', $member->membership_status);
        $this->assertSame(now()->toDateString(), $member->left_at?->toDateString());
        $this->assertFalse($memberUser->is_active);
        $this->assertNull($memberUser->remember_token);
        $this->assertDatabaseHas('members', ['id' => $member->id]);
        $this->assertDatabaseHas('users', ['id' => $memberUser->id]);

        $this->actingAs($admin)->post(route('logout'));

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'deaktif@kaskita.test',
                'password' => 'MemberPass123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $sessionResponse = $this->actingAs($memberUser)
            ->get(route('member.dashboard'));

        $sessionResponse->assertRedirect(route('login'));
        $sessionResponse->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_can_activate_inactive_member_preserving_password_and_restoring_login(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->inactive()->create([
            'email' => 'reaktif@kaskita.test',
            'password' => 'ExistingPass789',
        ]);
        $originalPasswordHash = $memberUser->password;

        $member = Member::factory()->for($memberUser)->inactive('2026-05-10')->create([
            'joined_at' => '2026-01-10',
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.members.activate', $member));

        $response->assertRedirect(route('admin.members.show', $member));
        $response->assertSessionHas('status', 'Anggota berhasil diaktifkan kembali.');

        $member->refresh();
        $memberUser->refresh();

        $this->assertSame('active', $member->membership_status);
        $this->assertNull($member->left_at);
        $this->assertTrue($memberUser->is_active);
        $this->assertSame($originalPasswordHash, $memberUser->password);

        $this->actingAs($admin)->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'reaktif@kaskita.test',
            'password' => 'ExistingPass789',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($memberUser);

        $this->get(route('member.dashboard'))->assertOk();
    }

    public function test_redundant_deactivate_and_activate_actions_are_prevented(): void
    {
        $admin = User::factory()->admin()->create();

        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2025-10-01')->create([
            'joined_at' => '2025-01-01',
        ]);

        $redundantDeactivate = $this->actingAs($admin)
            ->patch(route('admin.members.deactivate', $inactiveMember));

        $redundantDeactivate->assertRedirect(route('admin.members.show', $inactiveMember));
        $redundantDeactivate->assertSessionHas('error', 'Anggota ini sudah berstatus tidak aktif.');

        $inactiveMember->refresh();
        $this->assertSame('inactive', $inactiveMember->membership_status);
        $this->assertSame('2025-10-01', $inactiveMember->left_at?->toDateString());

        $activeMember = Member::factory()->create([
            'membership_status' => 'active',
            'left_at' => null,
        ]);

        $redundantActivate = $this->actingAs($admin)
            ->patch(route('admin.members.activate', $activeMember));

        $redundantActivate->assertRedirect(route('admin.members.show', $activeMember));
        $redundantActivate->assertSessionHas('error', 'Anggota ini sudah berstatus aktif.');

        $activeMember->refresh();
        $this->assertSame('active', $activeMember->membership_status);
        $this->assertNull($activeMember->left_at);
        $this->assertTrue($activeMember->user->is_active);
    }

    public function test_deactivating_and_activating_member_preserves_historical_financial_records(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create([
            'membership_status' => 'active',
            'joined_at' => '2026-01-01',
            'left_at' => null,
        ]);

        $now = now();

        $billId = DB::table('bills')->insertGetId([
            'created_by' => $admin->id,
            'title' => 'Iuran Bulanan Januari',
            'description' => 'Tagihan kas rutin',
            'amount' => 50000.00,
            'due_date' => '2026-01-31',
            'status' => 'published',
            'published_at' => $now,
            'cancelled_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $billMemberId = DB::table('bill_members')->insertGetId([
            'bill_id' => $billId,
            'member_id' => $member->id,
            'status' => 'paid',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $paymentId = DB::table('payments')->insertGetId([
            'bill_member_id' => $billMemberId,
            'amount' => 50000.00,
            'proof_path' => 'proofs/januari-001.jpg',
            'status' => 'verified',
            'reviewed_by' => $admin->id,
            'reviewed_at' => $now,
            'rejection_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.members.deactivate', $member))
            ->assertRedirect(route('admin.members.show', $member));

        $this->assertDatabaseHas('users', ['id' => $member->user_id, 'is_active' => false]);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'membership_status' => 'inactive']);
        $this->assertDatabaseHas('bills', ['id' => $billId, 'title' => 'Iuran Bulanan Januari']);
        $this->assertDatabaseHas('bill_members', ['id' => $billMemberId, 'member_id' => $member->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'bill_member_id' => $billMemberId, 'status' => 'verified']);

        $this->actingAs($admin)
            ->patch(route('admin.members.activate', $member))
            ->assertRedirect(route('admin.members.show', $member));

        $this->assertDatabaseHas('users', ['id' => $member->user_id, 'is_active' => true]);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'membership_status' => 'active', 'left_at' => null]);
        $this->assertDatabaseHas('bills', ['id' => $billId]);
        $this->assertDatabaseHas('bill_members', ['id' => $billMemberId, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'verified']);
    }

    public function test_status_update_failure_rolls_back_member_and_user_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $activeUser = User::factory()->member()->create([
            'remember_token' => 'KEEP_THIS_TOKEN',
        ]);
        $activeMember = Member::factory()->for($activeUser)->create([
            'membership_status' => 'active',
            'left_at' => null,
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-15')->create();

        $originalDispatcher = User::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $updatingEvent = 'eloquent.updating: '.User::class;
        $originalUpdatingListeners = $originalDispatcher->getRawListeners()[$updatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        User::setEventDispatcher($isolatedDispatcher);

        User::updating(function (): void {
            throw new RuntimeException('Simulated user status update failure.');
        });

        try {
            $this->withoutExceptionHandling();

            try {
                $this->actingAs($admin)
                    ->patch(route('admin.members.deactivate', $activeMember));

                $this->fail('Expected RuntimeException on deactivate was not thrown.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Simulated user status update failure.', $exception->getMessage());
            }

            try {
                $this->actingAs($admin)
                    ->patch(route('admin.members.activate', $inactiveMember));

                $this->fail('Expected RuntimeException on activate was not thrown.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Simulated user status update failure.', $exception->getMessage());
            }
        } finally {
            User::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, User::getEventDispatcher());
        $this->assertSame(
            $originalUpdatingListeners,
            $originalDispatcher->getRawListeners()[$updatingEvent] ?? []
        );

        $activeMember->refresh();
        $activeUser->refresh();
        $this->assertSame('active', $activeMember->membership_status);
        $this->assertNull($activeMember->left_at);
        $this->assertTrue($activeUser->is_active);
        $this->assertSame('KEEP_THIS_TOKEN', $activeUser->remember_token);

        $inactiveMember->refresh();
        $inactiveUser->refresh();
        $this->assertSame('inactive', $inactiveMember->membership_status);
        $this->assertSame('2026-04-15', $inactiveMember->left_at?->toDateString());
        $this->assertFalse($inactiveUser->is_active);
    }

    public function test_member_detail_page_shows_appropriate_status_action_button(): void
    {
        $admin = User::factory()->admin()->create();

        $activeMember = Member::factory()->create([
            'membership_status' => 'active',
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-05-01')->create();

        $this->actingAs($admin)
            ->get(route('admin.members.show', $activeMember))
            ->assertOk()
            ->assertSee('Nonaktifkan Anggota')
            ->assertDontSee('Aktifkan Kembali Anggota');

        $this->actingAs($admin)
            ->get(route('admin.members.show', $inactiveMember))
            ->assertOk()
            ->assertSee('Aktifkan Kembali Anggota')
            ->assertDontSee('Nonaktifkan Anggota');
    }
}
