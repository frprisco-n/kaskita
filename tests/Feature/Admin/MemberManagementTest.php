<?php

namespace Tests\Feature\Admin;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
