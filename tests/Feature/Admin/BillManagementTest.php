<?php

namespace Tests\Feature\Admin;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BillManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_cannot_access_bill_list_or_detail(): void
    {
        $bill = Bill::factory()->create();

        $this->get(route('admin.bills.index'))
            ->assertRedirect(route('login'));

        $this->get(route('admin.bills.show', $bill))
            ->assertRedirect(route('login'));
    }

    public function test_member_receives_forbidden_when_accessing_admin_bill_pages(): void
    {
        $memberUser = User::factory()->member()->create();
        $bill = Bill::factory()->create();

        $this->actingAs($memberUser)
            ->get(route('admin.bills.index'))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->get(route('admin.bills.show', $bill))
            ->assertForbidden();
    }

    public function test_inactive_admin_is_logged_out_and_redirected_from_bill_pages(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $bill = Bill::factory()->create();

        $listResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.bills.index'));

        $listResponse->assertRedirect(route('login'));
        $listResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $detailResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.bills.show', $bill));

        $detailResponse->assertRedirect(route('login'));
        $detailResponse->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_can_view_bill_list_with_summary_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Kas Mei 2026',
            'amount' => 50000,
            'due_date' => '2026-05-31',
        ]);

        BillMember::factory()->for($bill)->paid()->create();
        BillMember::factory()->for($bill)->create();

        $response = $this->actingAs($admin)->get(route('admin.bills.index'));

        $response->assertOk();
        $response->assertViewIs('admin.bills.index');
        $response->assertSee('Iuran Kas Mei 2026');
        $response->assertSee('Rp 50.000');
        $response->assertSee('31 May 2026');
        $response->assertSee('Dipublikasikan');
        $response->assertSee('2 anggota');
        $response->assertSee('1 / 2 lunas');
        $response->assertSee(route('admin.bills.show', $bill));
    }

    public function test_admin_can_search_bills_by_title_and_treat_wildcards_literally(): void
    {
        $admin = User::factory()->admin()->create();

        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Iuran Rutin Januari',
        ]);
        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Kas Khusus 100% Sukarela',
        ]);
        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Dana Kegiatan_Tahunan',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['search' => 'Rutin Januari']))
            ->assertOk()
            ->assertSee('Iuran Rutin Januari')
            ->assertDontSee('Kas Khusus 100% Sukarela')
            ->assertDontSee('Dana Kegiatan_Tahunan');

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['search' => '100%']))
            ->assertOk()
            ->assertSee('Kas Khusus 100% Sukarela')
            ->assertDontSee('Iuran Rutin Januari')
            ->assertDontSee('Dana Kegiatan_Tahunan');

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['search' => '_Tahunan']))
            ->assertOk()
            ->assertSee('Dana Kegiatan_Tahunan')
            ->assertDontSee('Iuran Rutin Januari');
    }

    public function test_admin_can_filter_bills_by_status_and_fallback_for_invalid_status(): void
    {
        $admin = User::factory()->admin()->create();

        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Tagihan Draft Satu',
        ]);
        Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Tagihan Terbit Satu',
        ]);
        Bill::factory()->for($admin, 'creator')->cancelled()->create([
            'title' => 'Tagihan Batal Satu',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['status' => 'draft']))
            ->assertOk()
            ->assertSee('Tagihan Draft Satu')
            ->assertDontSee('Tagihan Terbit Satu')
            ->assertDontSee('Tagihan Batal Satu');

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['status' => 'published']))
            ->assertOk()
            ->assertSee('Tagihan Terbit Satu')
            ->assertDontSee('Tagihan Draft Satu')
            ->assertDontSee('Tagihan Batal Satu');

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['status' => 'cancelled']))
            ->assertOk()
            ->assertSee('Tagihan Batal Satu')
            ->assertDontSee('Tagihan Draft Satu')
            ->assertDontSee('Tagihan Terbit Satu');

        $this->actingAs($admin)
            ->get(route('admin.bills.index', ['status' => 'invalid-status']))
            ->assertOk()
            ->assertViewHas('status', 'all')
            ->assertSee('Tagihan Draft Satu')
            ->assertSee('Tagihan Terbit Satu')
            ->assertSee('Tagihan Batal Satu');
    }

    public function test_bill_list_pagination_preserves_search_and_status_query_parameters(): void
    {
        $admin = User::factory()->admin()->create();

        for ($i = 1; $i <= 12; $i++) {
            Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => sprintf('Tagihan Uji %02d', $i),
                'due_date' => Carbon::create(2026, 6, $i)->toDateString(),
            ]);
        }

        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Tagihan Uji Draft',
            'due_date' => '2026-07-01',
        ]);

        $pageOne = $this->actingAs($admin)->get(route('admin.bills.index', [
            'search' => 'Tagihan Uji',
            'status' => 'published',
        ]));

        $pageOne->assertOk();
        $pageOne->assertSee('Tagihan Uji 12');
        $pageOne->assertDontSee('Tagihan Uji 01');
        $pageOne->assertDontSee('Tagihan Uji Draft');
        $pageOne->assertSee('search=Tagihan%20Uji', false);
        $pageOne->assertSee('status=published', false);
        $pageOne->assertSee('page=2', false);

        $pageTwo = $this->actingAs($admin)->get(route('admin.bills.index', [
            'search' => 'Tagihan Uji',
            'status' => 'published',
            'page' => 2,
        ]));

        $pageTwo->assertOk();
        $pageTwo->assertSee('Tagihan Uji 01');
        $pageTwo->assertSee('Tagihan Uji 02');
        $pageTwo->assertDontSee('Tagihan Uji 12');
        $pageTwo->assertDontSee('Tagihan Uji Draft');
    }

    public function test_bill_list_displays_empty_state_when_no_bills_match(): void
    {
        $admin = User::factory()->admin()->create();
        Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Iuran Bulanan',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.bills.index', [
            'search' => 'tidak-ditemukan',
        ]));

        $response->assertOk();
        $response->assertSee('Tidak ada data tagihan yang ditemukan.');
    }

    public function test_bill_list_safely_falls_back_to_defaults_for_non_string_query_parameters(): void
    {
        $admin = User::factory()->admin()->create();

        Bill::factory()->for($admin, 'creator')->create(['title' => 'Tagihan Draft A']);
        Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Tagihan Terbit B']);

        $searchArrayResponse = $this->actingAs($admin)
            ->get(route('admin.bills.index').'?search[]=foo');

        $searchArrayResponse->assertOk();
        $searchArrayResponse->assertViewHas('search', '');
        $searchArrayResponse->assertViewHas('status', 'all');
        $searchArrayResponse->assertSee('Tagihan Draft A');
        $searchArrayResponse->assertSee('Tagihan Terbit B');

        $statusArrayResponse = $this->actingAs($admin)
            ->get(route('admin.bills.index').'?status[]=draft');

        $statusArrayResponse->assertOk();
        $statusArrayResponse->assertViewHas('search', '');
        $statusArrayResponse->assertViewHas('status', 'all');
        $statusArrayResponse->assertSee('Tagihan Draft A');
        $statusArrayResponse->assertSee('Tagihan Terbit B');
    }

    public function test_admin_can_view_bill_detail_with_recipients_summary_and_lifecycle_timestamps_without_exposing_sensitive_fields(): void
    {
        $creator = User::factory()->admin()->create([
            'name' => 'Bendahara Utama',
            'password' => 'creator-secret-pass',
            'remember_token' => 'CREATOR_TOKEN_98765',
        ]);

        $bill = Bill::factory()
            ->for($creator, 'creator')
            ->published(Carbon::create(2026, 4, 1, 9, 30))
            ->cancelled(Carbon::create(2026, 4, 5, 14, 15))
            ->create([
                'title' => 'Iuran Kas April 2026',
                'description' => 'Iuran operasional bulanan organisasi.',
                'amount' => 75000,
                'due_date' => '2026-04-30',
            ]);

        $memberUserB = User::factory()->member()->create([
            'name' => 'Budi Kedua',
            'password' => 'member-secret-pass',
            'remember_token' => 'MEMBER_TOKEN_54321',
        ]);
        $memberB = Member::factory()->for($memberUserB)->create([
            'member_number' => 'MBR-002',
        ]);

        $memberUserA = User::factory()->member()->create([
            'name' => 'Ayu Pertama',
        ]);
        $memberA = Member::factory()->for($memberUserA)->create([
            'member_number' => 'MBR-001',
        ]);

        $memberUserC = User::factory()->member()->create([
            'name' => 'Candra Ketiga',
        ]);
        $memberC = Member::factory()->for($memberUserC)->create([
            'member_number' => 'MBR-003',
        ]);

        BillMember::factory()->for($bill)->for($memberB)->create();
        BillMember::factory()->for($bill)->for($memberA)->paid()->create();
        BillMember::factory()->for($bill)->for($memberC)->cancelled()->create();

        $response = $this->actingAs($creator)
            ->get(route('admin.bills.show', $bill));

        $response->assertOk();
        $response->assertViewIs('admin.bills.show');
        $response->assertViewHas('summary', [
            'total' => 3,
            'paid' => 1,
            'unpaid' => 1,
            'cancelled' => 1,
        ]);

        $response->assertSee('Iuran Kas April 2026');
        $response->assertSee('Iuran operasional bulanan organisasi.');
        $response->assertSee('Rp 75.000');
        $response->assertSee('30 Apr 2026');
        $response->assertSee('Bendahara Utama');
        $response->assertSee('01 Apr 2026 09:30');
        $response->assertSee('05 Apr 2026 14:15');

        $response->assertSeeInOrder(['MBR-001', 'Ayu Pertama', 'MBR-002', 'Budi Kedua', 'MBR-003', 'Candra Ketiga']);
        $response->assertSee('Lunas');
        $response->assertSee('Belum Lunas');
        $response->assertSee('Dibatalkan');

        $response->assertDontSee('creator-secret-pass');
        $response->assertDontSee($creator->password);
        $response->assertDontSee('CREATOR_TOKEN_98765');
        $response->assertDontSee('member-secret-pass');
        $response->assertDontSee($memberUserB->password);
        $response->assertDontSee('MEMBER_TOKEN_54321');
    }

    public function test_bill_detail_handles_draft_bill_without_recipients_or_lifecycle_timestamps(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Tanpa Penerima',
            'description' => null,
            'published_at' => null,
            'cancelled_at' => null,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.bills.show', $bill));

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total' => 0,
            'paid' => 0,
            'unpaid' => 0,
            'cancelled' => 0,
        ]);
        $response->assertSee('Draft Tanpa Penerima');
        $response->assertSee('Belum ada penerima pada tagihan ini.');
        $response->assertDontSee('Tanggal Dipublikasikan');
        $response->assertDontSee('Tanggal Dibatalkan');
        $response->assertDontSee('Deskripsi');
    }

    public function test_nonexistent_bill_detail_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.bills.show', ['bill' => 999999]))
            ->assertNotFound();
    }

    public function test_bill_and_bill_member_factories_and_relationships_work_with_database_constraints(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create();

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'amount' => 100000,
        ]);

        $billMember = BillMember::factory()->for($bill)->for($member)->create();

        $this->assertSame('draft', $bill->status);
        $this->assertSame('100000.00', $bill->amount);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);
        $this->assertSame($admin->id, $bill->creator->id);
        $this->assertTrue($admin->createdBills->contains($bill));
        $this->assertTrue($bill->billMembers->contains($billMember));
        $this->assertSame($bill->id, $billMember->bill->id);
        $this->assertSame($member->id, $billMember->member->id);
        $this->assertSame('unpaid', $billMember->status);
        $this->assertTrue($member->billMembers->contains($billMember));

        $bill->fill([
            'created_by' => 999999,
            'status' => 'published',
            'published_at' => now(),
            'cancelled_at' => now(),
        ]);

        $this->assertSame($admin->id, $bill->created_by);
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);
    }

    public function test_guest_cannot_access_create_bill_page_or_store_bill(): void
    {
        $member = Member::factory()->create();

        $this->get(route('admin.bills.create'))
            ->assertRedirect(route('login'));

        $this->post(route('admin.bills.store'), [
            'title' => 'Iuran Guest',
            'amount' => 50000,
            'due_date' => now()->toDateString(),
            'member_ids' => [$member->id],
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_member_cannot_access_create_bill_page_or_store_bill(): void
    {
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create();

        $this->actingAs($memberUser)
            ->get(route('admin.bills.create'))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->post(route('admin.bills.store'), [
                'title' => 'Iuran Member',
                'amount' => 50000,
                'due_date' => now()->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_inactive_admin_cannot_access_create_bill_page_or_store_bill(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $member = Member::factory()->create();

        $createResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.bills.create'));

        $createResponse->assertRedirect(route('login'));
        $createResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $storeResponse = $this->actingAs($inactiveAdmin)
            ->post(route('admin.bills.store'), [
                'title' => 'Iuran Admin Nonaktif',
                'amount' => 50000,
                'due_date' => now()->toDateString(),
                'member_ids' => [$member->id],
            ]);

        $storeResponse->assertRedirect(route('login'));
        $storeResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_admin_can_view_create_bill_page_showing_only_active_members_without_sensitive_data(): void
    {
        $admin = User::factory()->admin()->create();

        $activeUser = User::factory()->member()->create([
            'name' => 'Anggota Aktif Satu',
            'email' => 'rahasia-aktif@kaskita.test',
            'password' => 'secret-active-pass',
            'remember_token' => 'ACTIVE_REMEMBER_TOKEN',
        ]);
        Member::factory()->for($activeUser)->create([
            'member_number' => 'MBR-ACT-001',
            'membership_status' => 'active',
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create([
            'name' => 'Anggota Nonaktif Dua',
        ]);
        Member::factory()->for($inactiveUser)->inactive('2026-03-01')->create([
            'member_number' => 'MBR-INACT-002',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.bills.create'));

        $response->assertOk();
        $response->assertViewIs('admin.bills.create');
        $response->assertSee('Tambah Tagihan');
        $response->assertSee('Anggota Aktif Satu');
        $response->assertSee('MBR-ACT-001');
        $response->assertDontSee('Anggota Nonaktif Dua');
        $response->assertDontSee('MBR-INACT-002');
        $response->assertDontSee('rahasia-aktif@kaskita.test');
        $response->assertDontSee('secret-active-pass');
        $response->assertDontSee($activeUser->password);
        $response->assertDontSee('ACTIVE_REMEMBER_TOKEN');
    }

    public function test_create_bill_page_shows_empty_state_when_no_active_members_exist(): void
    {
        $admin = User::factory()->admin()->create();

        $inactiveUser = User::factory()->member()->inactive()->create();
        Member::factory()->for($inactiveUser)->inactive('2026-03-01')->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.bills.create'));

        $response->assertOk();
        $response->assertSee('Belum ada anggota aktif yang dapat dipilih sebagai penerima tagihan.');
        $response->assertSee('disabled', false);
    }

    public function test_admin_can_create_draft_bill_with_active_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $memberOne = Member::factory()->create(['membership_status' => 'active']);
        $memberTwo = Member::factory()->create(['membership_status' => 'active']);
        $dueDate = now()->addDays(14)->toDateString();

        $response = $this->actingAs($admin)->post(route('admin.bills.store'), [
            'title' => '  Iuran Kas Juli 2026  ',
            'description' => '  Iuran bulanan rutin anggota.  ',
            'amount' => ' 50000.50 ',
            'due_date' => $dueDate,
            'member_ids' => [$memberOne->id, $memberTwo->id],
        ]);

        $bill = Bill::where('title', 'Iuran Kas Juli 2026')->first();
        $this->assertNotNull($bill);

        $response->assertRedirect(route('admin.bills.show', $bill));
        $response->assertSessionHas('status', 'Draft tagihan berhasil dibuat.');

        $this->assertSame($admin->id, $bill->created_by);
        $this->assertSame('Iuran Kas Juli 2026', $bill->title);
        $this->assertSame('Iuran bulanan rutin anggota.', $bill->description);
        $this->assertSame('50000.50', $bill->amount);
        $this->assertSame($dueDate, $bill->due_date->toDateString());
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);

        $this->assertDatabaseCount('bill_members', 2);
        $this->assertDatabaseHas('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $memberOne->id,
            'status' => 'unpaid',
        ]);
        $this->assertDatabaseHas('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $memberTwo->id,
            'status' => 'unpaid',
        ]);
    }

    public function test_create_bill_ignores_server_controlled_fields_from_client(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $response = $this->actingAs($admin)->post(route('admin.bills.store'), [
            'title' => 'Tagihan Anti Tamper',
            'description' => null,
            'amount' => 25000,
            'due_date' => now()->toDateString(),
            'member_ids' => [$member->id],
            'created_by' => $otherAdmin->id,
            'status' => 'published',
            'published_at' => now()->toDateTimeString(),
            'cancelled_at' => now()->toDateTimeString(),
        ]);

        $bill = Bill::where('title', 'Tagihan Anti Tamper')->firstOrFail();

        $response->assertRedirect(route('admin.bills.show', $bill));
        $this->assertSame($admin->id, $bill->created_by);
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);
    }

    public function test_create_bill_rejects_missing_empty_non_array_invalid_inactive_nonexistent_and_duplicate_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-03-01')->create();

        $basePayload = [
            'title' => 'Iuran Validasi Penerima',
            'amount' => 50000,
            'due_date' => now()->toDateString(),
        ];

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), $basePayload)
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('member_ids');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => [],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('member_ids');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => (string) $activeMember->id,
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('member_ids');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => [999999],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('member_ids.0');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => [$inactiveMember->id],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('member_ids.0');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => ['not-an-int', [$activeMember->id]],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['member_ids.0', 'member_ids.1']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => [$activeMember->id, $activeMember->id],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['member_ids.0', 'member_ids.1']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), array_merge($basePayload, [
                'member_ids' => [$activeMember->id, (string) $activeMember->id],
            ]))
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['member_ids.0', 'member_ids.1']);

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_create_bill_validates_title_description_amount_and_due_date(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), [])
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['title', 'amount', 'due_date', 'member_ids']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), [
                'title' => str_repeat('T', 101),
                'description' => ['array-description'],
                'amount' => 0,
                'due_date' => now()->subDay()->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['title', 'description', 'amount', 'due_date']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), [
                'title' => ['array-title'],
                'amount' => -5000,
                'due_date' => 'bukan-tanggal',
                'member_ids' => [$member->id],
            ])
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors(['title', 'amount', 'due_date']);

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), [
                'title' => 'Nominal Terlalu Banyak Desimal',
                'amount' => '50000.123',
                'due_date' => now()->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('amount');

        $this->actingAs($admin)
            ->from(route('admin.bills.create'))
            ->post(route('admin.bills.store'), [
                'title' => 'Nominal Eksponen Batas',
                'amount' => '1e1000',
                'due_date' => now()->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertRedirect(route('admin.bills.create'))
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_bill_amount_validation_rejects_extreme_exponent_inputs_on_store_and_update(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        foreach (['1e1000', '1e1000000'] as $extremeAmount) {
            $this->actingAs($admin)
                ->from(route('admin.bills.create'))
                ->post(route('admin.bills.store'), [
                    'title' => 'Tagihan Eksponen Ekstrem',
                    'amount' => $extremeAmount,
                    'due_date' => now()->toDateString(),
                    'member_ids' => [$member->id],
                ])
                ->assertRedirect(route('admin.bills.create'))
                ->assertSessionHasErrors(['amount'])
                ->assertSessionDoesntHaveErrors(['title', 'due_date', 'member_ids']);
        }

        $this->assertDatabaseCount('bills', 0);

        $draftBill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Uji Eksponen',
            'amount' => '50000.00',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($draftBill)->for($member)->create();

        foreach (['1e1000', '1e1000000'] as $extremeAmount) {
            $this->actingAs($admin)
                ->from(route('admin.bills.edit', $draftBill))
                ->put(route('admin.bills.update', $draftBill), [
                    'title' => 'Draft Uji Eksponen Diubah',
                    'amount' => $extremeAmount,
                    'due_date' => now()->addDays(7)->toDateString(),
                    'member_ids' => [$member->id],
                ])
                ->assertRedirect(route('admin.bills.edit', $draftBill))
                ->assertSessionHasErrors(['amount'])
                ->assertSessionDoesntHaveErrors(['title', 'due_date', 'member_ids']);
        }

        $draftBill->refresh();
        $this->assertSame('Draft Uji Eksponen', $draftBill->title);
        $this->assertSame('50000.00', (string) $draftBill->amount);
    }

    public function test_bill_member_creation_failure_rolls_back_created_bill_and_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $memberOne = Member::factory()->create(['membership_status' => 'active']);
        $memberTwo = Member::factory()->create(['membership_status' => 'active']);

        $originalDispatcher = BillMember::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $creatingEvent = 'eloquent.creating: '.BillMember::class;
        $originalCreatingListeners = $originalDispatcher->getRawListeners()[$creatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        BillMember::setEventDispatcher($isolatedDispatcher);

        $attempt = 0;
        BillMember::creating(function () use (&$attempt): void {
            $attempt++;

            if ($attempt === 2) {
                throw new RuntimeException('Simulated bill member creation failure.');
            }
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)->post(route('admin.bills.store'), [
                'title' => 'Tagihan Rollback',
                'description' => 'Harus batal seluruhnya jika recipient gagal.',
                'amount' => 50000,
                'due_date' => now()->toDateString(),
                'member_ids' => [$memberOne->id, $memberTwo->id],
            ]);

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated bill member creation failure.', $exception->getMessage());
        } finally {
            BillMember::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, BillMember::getEventDispatcher());
        $this->assertSame(
            $originalCreatingListeners,
            $originalDispatcher->getRawListeners()[$creatingEvent] ?? []
        );

        $this->assertDatabaseCount('bills', 0);
        $this->assertDatabaseCount('bill_members', 0);
    }

    public function test_guest_cannot_access_edit_bill_page_or_update_bill(): void
    {
        $member = Member::factory()->create(['membership_status' => 'active']);
        $bill = Bill::factory()->create(['title' => 'Draft Asli']);
        BillMember::factory()->for($bill)->for($member)->create();

        $this->get(route('admin.bills.edit', $bill))
            ->assertRedirect(route('login'));

        $this->put(route('admin.bills.update', $bill), [
            'title' => 'Diubah Guest',
            'amount' => 99000,
            'due_date' => now()->addDays(5)->toDateString(),
            'member_ids' => [$member->id],
        ])->assertRedirect(route('login'));

        $this->assertSame('Draft Asli', $bill->fresh()->title);
    }

    public function test_member_cannot_access_edit_bill_page_or_update_bill(): void
    {
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->create(['title' => 'Draft Milik Admin']);
        BillMember::factory()->for($bill)->for($member)->create();

        $this->actingAs($memberUser)
            ->get(route('admin.bills.edit', $bill))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Diubah Member',
                'amount' => 99000,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertForbidden();

        $this->assertSame('Draft Milik Admin', $bill->fresh()->title);
    }

    public function test_inactive_admin_cannot_access_edit_bill_page_or_update_bill(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);
        $bill = Bill::factory()->create(['title' => 'Draft Admin Nonaktif']);
        BillMember::factory()->for($bill)->for($member)->create();

        $editResponse = $this->actingAs($inactiveAdmin)
            ->get(route('admin.bills.edit', $bill));

        $editResponse->assertRedirect(route('login'));
        $editResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $updateResponse = $this->actingAs($inactiveAdmin)
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Diubah Admin Nonaktif',
                'amount' => 99000,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$member->id],
            ]);

        $updateResponse->assertRedirect(route('login'));
        $updateResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertSame('Draft Admin Nonaktif', $bill->fresh()->title);
    }

    public function test_nonexistent_bill_edit_and_update_return_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.bills.edit', ['bill' => 999999]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(route('admin.bills.update', ['bill' => 999999]), [
                'title' => 'Tidak Ada',
                'amount' => 50000,
                'due_date' => now()->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertNotFound();
    }

    public function test_published_and_cancelled_bills_cannot_be_edited_or_updated(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $publishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Tagihan Sudah Terbit',
            'amount' => 50000,
        ]);
        BillMember::factory()->for($publishedBill)->for($member)->create();

        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
            'title' => 'Tagihan Sudah Batal',
            'amount' => 60000,
        ]);
        BillMember::factory()->for($cancelledBill)->for($member)->cancelled()->create();

        $this->actingAs($admin)
            ->get(route('admin.bills.edit', $publishedBill))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('admin.bills.update', $publishedBill), [
                'title' => 'Coba Edit Published',
                'amount' => 99999,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.bills.edit', $cancelledBill))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('admin.bills.update', $cancelledBill), [
                'title' => 'Coba Edit Cancelled',
                'amount' => 99999,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertForbidden();

        $this->assertSame('Tagihan Sudah Terbit', $publishedBill->fresh()->title);
        $this->assertSame('50000.00', $publishedBill->fresh()->amount);
        $this->assertSame('Tagihan Sudah Batal', $cancelledBill->fresh()->title);
        $this->assertSame('60000.00', $cancelledBill->fresh()->amount);

        $this->actingAs($admin)
            ->get(route('admin.bills.show', $publishedBill))
            ->assertOk()
            ->assertDontSee('Edit Draft');

        $this->actingAs($admin)
            ->get(route('admin.bills.show', $cancelledBill))
            ->assertOk()
            ->assertDontSee('Edit Draft');

        $this->actingAs($admin)
            ->get(route('admin.bills.index'))
            ->assertOk()
            ->assertDontSee(route('admin.bills.edit', $publishedBill))
            ->assertDontSee(route('admin.bills.edit', $cancelledBill));
    }

    public function test_admin_can_view_edit_draft_bill_page_with_prefilled_data_and_inactive_recipient_notice(): void
    {
        $admin = User::factory()->admin()->create();

        $activeUser = User::factory()->member()->create([
            'name' => 'Siti Aktif',
            'email' => 'siti-rahasia@kaskita.test',
            'password' => 'secret-edit-bill-pass',
            'remember_token' => 'SECRET_BILL_EDIT_TOKEN',
        ]);
        $activeMember = Member::factory()->for($activeUser)->create([
            'member_number' => 'MBR-ED-001',
            'membership_status' => 'active',
        ]);

        $inactiveUser = User::factory()->member()->inactive()->create([
            'name' => 'Rudi Keluar',
        ]);
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create([
            'member_number' => 'MBR-ED-002',
        ]);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Iuran Agustus',
            'description' => 'Keterangan awal draft.',
            'amount' => 45000,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        BillMember::factory()->for($bill)->for($activeMember)->create();
        BillMember::factory()->for($bill)->for($inactiveMember)->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.bills.edit', $bill));

        $response->assertOk();
        $response->assertViewIs('admin.bills.edit');
        $response->assertSee('Edit Draft Tagihan');
        $response->assertSee('Draft Iuran Agustus');
        $response->assertSee('Keterangan awal draft.');
        $response->assertSee('45000.00');
        $response->assertSee('Siti Aktif');
        $response->assertSee('MBR-ED-001');
        $response->assertSee('Beberapa penerima sebelumnya kini berstatus tidak aktif');
        $response->assertSee('MBR-ED-002');
        $response->assertSee('Rudi Keluar');

        $response->assertDontSee('siti-rahasia@kaskita.test');
        $response->assertDontSee('secret-edit-bill-pass');
        $response->assertDontSee($activeUser->password);
        $response->assertDontSee('SECRET_BILL_EDIT_TOKEN');

        $this->actingAs($admin)
            ->get(route('admin.bills.show', $bill))
            ->assertOk()
            ->assertSee('Edit Draft')
            ->assertSee(route('admin.bills.edit', $bill));

        $this->actingAs($admin)
            ->get(route('admin.bills.index'))
            ->assertOk()
            ->assertSee(route('admin.bills.edit', $bill));
    }

    public function test_admin_can_update_draft_bill_and_sync_recipients_preserving_retained_ids(): void
    {
        $creator = User::factory()->admin()->create();
        $editorAdmin = User::factory()->admin()->create();

        $retainedMember = Member::factory()->create(['membership_status' => 'active']);
        $removedMember = Member::factory()->create(['membership_status' => 'active']);
        $addedMember = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($creator, 'creator')->create([
            'title' => 'Draft Lama',
            'description' => 'Deskripsi lama',
            'amount' => 30000,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $retainedRow = BillMember::factory()->for($bill)->for($retainedMember)->create();
        BillMember::factory()->for($bill)->for($removedMember)->create();

        $newDueDate = now()->addDays(15)->toDateString();

        $response = $this->actingAs($editorAdmin)->put(route('admin.bills.update', $bill), [
            'title' => '  Draft Diperbarui  ',
            'description' => '  Deskripsi baru yang diperbarui.  ',
            'amount' => ' 65000.25 ',
            'due_date' => $newDueDate,
            'member_ids' => [$retainedMember->id, $addedMember->id],
        ]);

        $response->assertRedirect(route('admin.bills.show', $bill));
        $response->assertSessionHas('status', 'Draft tagihan berhasil diperbarui.');

        $bill->refresh();

        $this->assertSame($creator->id, $bill->created_by);
        $this->assertSame('Draft Diperbarui', $bill->title);
        $this->assertSame('Deskripsi baru yang diperbarui.', $bill->description);
        $this->assertSame('65000.25', $bill->amount);
        $this->assertSame($newDueDate, $bill->due_date->toDateString());
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);

        $this->assertDatabaseCount('bill_members', 2);
        $this->assertDatabaseHas('bill_members', [
            'id' => $retainedRow->id,
            'bill_id' => $bill->id,
            'member_id' => $retainedMember->id,
            'status' => 'unpaid',
        ]);
        $this->assertDatabaseHas('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $addedMember->id,
            'status' => 'unpaid',
        ]);
        $this->assertDatabaseMissing('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $removedMember->id,
        ]);
    }

    public function test_updating_draft_bill_removes_previous_inactive_recipients_and_rejects_resubmitting_them(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create();

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Dengan Nonaktif',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        BillMember::factory()->for($bill)->for($activeMember)->create();
        BillMember::factory()->for($bill)->for($inactiveMember)->create();

        $this->actingAs($admin)
            ->from(route('admin.bills.edit', $bill))
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Draft Coba Pertahankan Nonaktif',
                'amount' => 50000,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$activeMember->id, $inactiveMember->id],
            ])
            ->assertRedirect(route('admin.bills.edit', $bill))
            ->assertSessionHasErrors('member_ids.1');

        $this->assertDatabaseCount('bill_members', 2);

        $this->actingAs($admin)
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Draft Bersih Dari Nonaktif',
                'amount' => 50000,
                'due_date' => now()->addDays(5)->toDateString(),
                'member_ids' => [$activeMember->id],
            ])
            ->assertRedirect(route('admin.bills.show', $bill))
            ->assertSessionHas('status', 'Draft tagihan berhasil diperbarui.');

        $this->assertDatabaseCount('bill_members', 1);
        $this->assertDatabaseHas('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $activeMember->id,
            'status' => 'unpaid',
        ]);
        $this->assertDatabaseMissing('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $inactiveMember->id,
        ]);
    }

    public function test_update_draft_bill_ignores_protected_fields_and_delete_route_is_not_allowed(): void
    {
        $creator = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($creator, 'creator')->create([
            'title' => 'Draft Proteksi',
            'amount' => 40000,
            'due_date' => now()->addDays(4)->toDateString(),
        ]);
        BillMember::factory()->for($bill)->for($member)->create();

        $this->actingAs($creator)->put(route('admin.bills.update', $bill), [
            'title' => 'Draft Proteksi Diubah',
            'amount' => 55000,
            'due_date' => now()->addDays(6)->toDateString(),
            'member_ids' => [$member->id],
            'created_by' => $otherAdmin->id,
            'status' => 'published',
            'published_at' => now()->toDateTimeString(),
            'cancelled_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('admin.bills.show', $bill));

        $bill->refresh();
        $this->assertSame('Draft Proteksi Diubah', $bill->title);
        $this->assertSame($creator->id, $bill->created_by);
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertNull($bill->cancelled_at);

        $this->actingAs($creator)
            ->delete(route('admin.bills.show', $bill))
            ->assertStatus(405);

        $this->assertDatabaseHas('bills', ['id' => $bill->id]);
    }

    public function test_update_draft_bill_validates_fields_and_recipients_without_partial_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Tetap Utuh',
            'amount' => 50000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($bill)->for($member)->create();

        $this->actingAs($admin)
            ->from(route('admin.bills.edit', $bill))
            ->put(route('admin.bills.update', $bill), [])
            ->assertRedirect(route('admin.bills.edit', $bill))
            ->assertSessionHasErrors(['title', 'amount', 'due_date', 'member_ids']);

        $this->actingAs($admin)
            ->from(route('admin.bills.edit', $bill))
            ->put(route('admin.bills.update', $bill), [
                'title' => str_repeat('X', 101),
                'description' => ['array-desc'],
                'amount' => 0,
                'due_date' => now()->subDay()->toDateString(),
                'member_ids' => [$member->id, (string) $member->id],
            ])
            ->assertRedirect(route('admin.bills.edit', $bill))
            ->assertSessionHasErrors(['title', 'description', 'amount', 'due_date', 'member_ids.0', 'member_ids.1']);

        $this->actingAs($admin)
            ->from(route('admin.bills.edit', $bill))
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Nominal Invalid',
                'amount' => '10000.999',
                'due_date' => now()->toDateString(),
                'member_ids' => [999999, 'abc', [$member->id]],
            ])
            ->assertRedirect(route('admin.bills.edit', $bill))
            ->assertSessionHasErrors(['amount', 'member_ids.0', 'member_ids.1', 'member_ids.2']);

        $bill->refresh();
        $this->assertSame('Draft Tetap Utuh', $bill->title);
        $this->assertSame('50000.00', $bill->amount);
        $this->assertDatabaseCount('bill_members', 1);
    }

    public function test_update_draft_bill_rolls_back_when_recipient_synchronization_fails(): void
    {
        $admin = User::factory()->admin()->create();
        $existingMember = Member::factory()->create(['membership_status' => 'active']);
        $newMember = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Judul Sebelum Gagal',
            'amount' => 40000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $existingRow = BillMember::factory()->for($bill)->for($existingMember)->create();

        $originalDispatcher = BillMember::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $creatingEvent = 'eloquent.creating: '.BillMember::class;
        $originalCreatingListeners = $originalDispatcher->getRawListeners()[$creatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        BillMember::setEventDispatcher($isolatedDispatcher);

        BillMember::creating(function (): void {
            throw new RuntimeException('Simulated recipient sync failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)->put(route('admin.bills.update', $bill), [
                'title' => 'Judul Setelah Gagal',
                'amount' => 90000,
                'due_date' => now()->addDays(10)->toDateString(),
                'member_ids' => [$newMember->id],
            ]);

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated recipient sync failure.', $exception->getMessage());
        } finally {
            BillMember::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, BillMember::getEventDispatcher());
        $this->assertSame(
            $originalCreatingListeners,
            $originalDispatcher->getRawListeners()[$creatingEvent] ?? []
        );

        $bill->refresh();
        $this->assertSame('Judul Sebelum Gagal', $bill->title);
        $this->assertSame('40000.00', $bill->amount);
        $this->assertDatabaseCount('bill_members', 1);
        $this->assertDatabaseHas('bill_members', [
            'id' => $existingRow->id,
            'bill_id' => $bill->id,
            'member_id' => $existingMember->id,
            'status' => 'unpaid',
        ]);
    }

    public function test_update_draft_bill_aborts_and_rolls_back_when_unexpected_non_unpaid_recipient_exists(): void
    {
        $admin = User::factory()->admin()->create();
        $memberOne = Member::factory()->create(['membership_status' => 'active']);
        $memberTwo = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Anomali Status',
            'amount' => 50000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $paidAnomaly = BillMember::factory()->for($bill)->for($memberOne)->paid()->create();

        $this->actingAs($admin)
            ->put(route('admin.bills.update', $bill), [
                'title' => 'Seharusnya Dibatalkan',
                'amount' => 80000,
                'due_date' => now()->addDays(10)->toDateString(),
                'member_ids' => [$memberTwo->id],
            ])
            ->assertStatus(409);

        $bill->refresh();
        $this->assertSame('Draft Anomali Status', $bill->title);
        $this->assertSame('50000.00', $bill->amount);
        $this->assertDatabaseCount('bill_members', 1);
        $this->assertDatabaseHas('bill_members', [
            'id' => $paidAnomaly->id,
            'bill_id' => $bill->id,
            'member_id' => $memberOne->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseMissing('bill_members', [
            'bill_id' => $bill->id,
            'member_id' => $memberTwo->id,
        ]);
    }

    public function test_guest_member_and_inactive_admin_cannot_publish_bill(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $memberUser = User::factory()->member()->create();
        $recipient = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($bill)->for($recipient)->create();

        $this->patch(route('admin.bills.publish', $bill))
            ->assertRedirect(route('login'));

        $this->actingAs($memberUser)
            ->patch(route('admin.bills.publish', $bill))
            ->assertForbidden();

        $this->actingAs($inactiveAdmin)
            ->patch(route('admin.bills.publish', $bill))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($admin)
            ->patch('/admin/bills/999999/publish')
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.bills.publish', $bill))
            ->assertStatus(405);

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
    }

    public function test_admin_can_publish_valid_draft_bill_and_lock_it_against_editing(): void
    {
        $creator = User::factory()->admin()->create();
        $publisherAdmin = User::factory()->admin()->create();
        $memberOne = Member::factory()->create(['membership_status' => 'active']);
        $memberTwo = Member::factory()->create(['membership_status' => 'active']);

        try {
            Carbon::setTestNow(Carbon::create(2026, 6, 15, 10, 0, 0));

            $bill = Bill::factory()->for($creator, 'creator')->create([
                'title' => 'Iuran Bulanan Juni 2026',
                'description' => 'Iuran wajib bulanan anggota aktif.',
                'amount' => 75000.50,
                'due_date' => '2026-06-15',
            ]);

            $billMemberOne = BillMember::factory()->for($bill)->for($memberOne)->create();
            $billMemberTwo = BillMember::factory()->for($bill)->for($memberTwo)->create();

            Carbon::setTestNow(Carbon::create(2026, 6, 15, 10, 30, 0));

            $response = $this->actingAs($publisherAdmin)
                ->patch(route('admin.bills.publish', $bill));

            $response->assertRedirect(route('admin.bills.show', $bill));
            $response->assertSessionHas('status', 'Tagihan berhasil dipublikasikan.');
            $response->assertSessionMissing('error');

            $bill->refresh();
            $this->assertSame('published', $bill->status);
            $this->assertSame('2026-06-15 10:30:00', $bill->published_at?->toDateTimeString());
            $this->assertSame($creator->id, $bill->created_by);
            $this->assertSame('Iuran Bulanan Juni 2026', $bill->title);
            $this->assertSame('Iuran wajib bulanan anggota aktif.', $bill->description);
            $this->assertSame('75000.50', $bill->amount);
            $this->assertSame('2026-06-15', $bill->due_date->toDateString());
            $this->assertNull($bill->cancelled_at);

            $this->assertDatabaseCount('bill_members', 2);

            $billMemberOne->refresh();
            $billMemberTwo->refresh();

            $this->assertSame($memberOne->id, $billMemberOne->member_id);
            $this->assertSame('unpaid', $billMemberOne->status);
            $this->assertSame('2026-06-15 10:00:00', $billMemberOne->created_at?->toDateTimeString());
            $this->assertSame('2026-06-15 10:00:00', $billMemberOne->updated_at?->toDateTimeString());

            $this->assertSame($memberTwo->id, $billMemberTwo->member_id);
            $this->assertSame('unpaid', $billMemberTwo->status);
            $this->assertSame('2026-06-15 10:00:00', $billMemberTwo->created_at?->toDateTimeString());
            $this->assertSame('2026-06-15 10:00:00', $billMemberTwo->updated_at?->toDateTimeString());

            $this->actingAs($publisherAdmin)
                ->get(route('admin.bills.edit', $bill))
                ->assertForbidden();

            $this->actingAs($publisherAdmin)
                ->put(route('admin.bills.update', $bill), [
                    'title' => 'Coba Edit Setelah Publish',
                    'amount' => 99999,
                    'due_date' => '2026-06-20',
                    'member_ids' => [$memberOne->id],
                ])
                ->assertForbidden();

            $this->actingAs($publisherAdmin)
                ->get(route('admin.bills.show', $bill))
                ->assertOk()
                ->assertSee('Dipublikasikan')
                ->assertSee('Tanggal Dipublikasikan')
                ->assertSee('15 Jun 2026 10:30')
                ->assertDontSee('Edit Draft')
                ->assertDontSee('Publikasikan Tagihan');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_publish_bill_ignores_malicious_payload_fields_and_uses_server_timestamp(): void
    {
        $creator = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 1, 14, 45, 0));

            $bill = Bill::factory()->for($creator, 'creator')->create([
                'title' => 'Iuran Asli',
                'description' => 'Deskripsi asli.',
                'amount' => 50000,
                'due_date' => '2026-07-10',
            ]);
            $billMember = BillMember::factory()->for($bill)->for($member)->create();

            $response = $this->actingAs($creator)->patch(route('admin.bills.publish', $bill), [
                'status' => 'cancelled',
                'published_at' => '2020-01-01 00:00:00',
                'cancelled_at' => '2026-07-01 14:45:00',
                'created_by' => $otherAdmin->id,
                'title' => 'Judul Manipulasi',
                'description' => 'Deskripsi Manipulasi',
                'amount' => 1,
                'due_date' => '2030-12-31',
                'member_ids' => [],
            ]);

            $response->assertRedirect(route('admin.bills.show', $bill));
            $response->assertSessionHas('status', 'Tagihan berhasil dipublikasikan.');

            $bill->refresh();
            $this->assertSame('published', $bill->status);
            $this->assertSame('2026-07-01 14:45:00', $bill->published_at?->toDateTimeString());
            $this->assertNull($bill->cancelled_at);
            $this->assertSame($creator->id, $bill->created_by);
            $this->assertSame('Iuran Asli', $bill->title);
            $this->assertSame('Deskripsi asli.', $bill->description);
            $this->assertSame('50000.00', $bill->amount);
            $this->assertSame('2026-07-10', $bill->due_date->toDateString());

            $this->assertDatabaseCount('bill_members', 1);
            $this->assertDatabaseHas('bill_members', [
                'id' => $billMember->id,
                'bill_id' => $bill->id,
                'member_id' => $member->id,
                'status' => 'unpaid',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_publish_bill_is_blocked_when_draft_has_no_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.bills.publish', $bill));

        $response->assertRedirect(route('admin.bills.show', $bill));
        $response->assertSessionHas('error', 'Tagihan draft harus memiliki minimal satu penerima sebelum dipublikasikan.');
        $response->assertSessionMissing('status');

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
    }

    public function test_publish_bill_is_blocked_when_draft_has_inactive_recipient_without_removing_recipients(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create();

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $activeRow = BillMember::factory()->for($bill)->for($activeMember)->create();
        $inactiveRow = BillMember::factory()->for($bill)->for($inactiveMember)->create();

        $response = $this->actingAs($admin)
            ->patch(route('admin.bills.publish', $bill));

        $response->assertRedirect(route('admin.bills.show', $bill));
        $response->assertSessionHas('error', 'Tagihan draft masih memiliki penerima tidak aktif. Edit draft terlebih dahulu sebelum mempublikasikan.');
        $response->assertSessionMissing('status');

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);

        $this->assertDatabaseCount('bill_members', 2);
        $this->assertDatabaseHas('bill_members', ['id' => $activeRow->id, 'status' => 'unpaid']);
        $this->assertDatabaseHas('bill_members', ['id' => $inactiveRow->id, 'status' => 'unpaid']);
    }

    public function test_publish_bill_is_blocked_when_draft_due_date_is_in_the_past(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->subDay()->toDateString(),
        ]);
        BillMember::factory()->for($bill)->for($activeMember)->create();

        $response = $this->actingAs($admin)
            ->patch(route('admin.bills.publish', $bill));

        $response->assertRedirect(route('admin.bills.show', $bill));
        $response->assertSessionHas('error', 'Tenggat pembayaran sudah lewat. Edit draft terlebih dahulu untuk memperbarui tenggat pembayaran.');
        $response->assertSessionMissing('status');

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
    }

    public function test_publish_bill_is_blocked_for_already_published_and_cancelled_bills(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);

        try {
            Carbon::setTestNow(Carbon::create(2026, 5, 10, 12, 0, 0));

            $originalPublishedAt = Carbon::create(2026, 5, 1, 8, 0, 0);
            $publishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'due_date' => '2026-05-20',
                'published_at' => $originalPublishedAt,
            ]);
            BillMember::factory()->for($publishedBill)->for($activeMember)->create();

            $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
                'due_date' => '2026-05-20',
                'published_at' => null,
            ]);
            BillMember::factory()->for($cancelledBill)->for($activeMember)->create();

            $this->actingAs($admin)
                ->patch(route('admin.bills.publish', $publishedBill))
                ->assertRedirect(route('admin.bills.show', $publishedBill))
                ->assertSessionHas('error', 'Tagihan ini sudah dipublikasikan.')
                ->assertSessionMissing('status');

            $publishedBill->refresh();
            $this->assertSame('published', $publishedBill->status);
            $this->assertSame('2026-05-01 08:00:00', $publishedBill->published_at?->toDateTimeString());

            $this->actingAs($admin)
                ->patch(route('admin.bills.publish', $cancelledBill))
                ->assertRedirect(route('admin.bills.show', $cancelledBill))
                ->assertSessionHas('error', 'Hanya tagihan berstatus draft yang dapat dipublikasikan.')
                ->assertSessionMissing('status');

            $cancelledBill->refresh();
            $this->assertSame('cancelled', $cancelledBill->status);
            $this->assertNull($cancelledBill->published_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_publish_bill_aborts_with_conflict_and_rolls_back_when_unexpected_non_unpaid_recipient_exists(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $paidAnomaly = BillMember::factory()->for($bill)->for($member)->paid()->create();

        $this->actingAs($admin)
            ->patch(route('admin.bills.publish', $bill))
            ->assertStatus(409);

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
        $this->assertDatabaseHas('bill_members', [
            'id' => $paidAnomaly->id,
            'bill_id' => $bill->id,
            'member_id' => $member->id,
            'status' => 'paid',
        ]);
    }

    public function test_publish_bill_rolls_back_when_saving_bill_fails(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($bill)->for($member)->create();

        $originalDispatcher = Bill::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $updatingEvent = 'eloquent.updating: '.Bill::class;
        $originalUpdatingListeners = $originalDispatcher->getRawListeners()[$updatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Bill::setEventDispatcher($isolatedDispatcher);

        Bill::updating(function (): void {
            throw new RuntimeException('Simulated publish save failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)
                ->patch(route('admin.bills.publish', $bill));

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated publish save failure.', $exception->getMessage());
        } finally {
            Bill::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Bill::getEventDispatcher());
        $this->assertSame(
            $originalUpdatingListeners,
            $originalDispatcher->getRawListeners()[$updatingEvent] ?? []
        );

        $bill->refresh();
        $this->assertSame('draft', $bill->status);
        $this->assertNull($bill->published_at);
    }

    public function test_publish_section_visibility_and_readiness_warnings_on_bill_detail_page(): void
    {
        $admin = User::factory()->admin()->create();
        $activeMember = Member::factory()->create(['membership_status' => 'active']);
        $inactiveUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-04-01')->create();

        $readyDraft = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($readyDraft)->for($activeMember)->create();

        $emptyDraft = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $inactiveDraft = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        BillMember::factory()->for($inactiveDraft)->for($inactiveMember)->create();

        $pastDueDraft = Bill::factory()->for($admin, 'creator')->create([
            'due_date' => now()->subDay()->toDateString(),
        ]);
        BillMember::factory()->for($pastDueDraft)->for($activeMember)->create();

        $publishedBill = Bill::factory()->for($admin, 'creator')->published()->create();
        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create();

        $readyResponse = $this->actingAs($admin)
            ->get(route('admin.bills.show', $readyDraft));
        $readyResponse->assertOk();
        $readyResponse->assertSee('Publikasikan Tagihan');
        $readyResponse->assertSee(route('admin.bills.publish', $readyDraft));
        $readyResponse->assertDontSee('Tagihan draft belum siap dipublikasikan:');
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*\sdisabled(?=\s|>|=)[^>]*>\s*Publikasikan Tagihan/s', $readyResponse->getContent());

        $emptyResponse = $this->actingAs($admin)
            ->get(route('admin.bills.show', $emptyDraft));
        $emptyResponse->assertOk();
        $emptyResponse->assertSee('Tagihan draft belum siap dipublikasikan:');
        $emptyResponse->assertSee('Tagihan harus memiliki minimal satu penerima.');
        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled(?=\s|>|=)[^>]*>\s*Publikasikan Tagihan/s', $emptyResponse->getContent());

        $inactiveResponse = $this->actingAs($admin)
            ->get(route('admin.bills.show', $inactiveDraft));
        $inactiveResponse->assertOk();
        $inactiveResponse->assertSee('Tagihan draft belum siap dipublikasikan:');
        $inactiveResponse->assertSee('Terdapat penerima berstatus tidak aktif.');
        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled(?=\s|>|=)[^>]*>\s*Publikasikan Tagihan/s', $inactiveResponse->getContent());

        $pastDueResponse = $this->actingAs($admin)
            ->get(route('admin.bills.show', $pastDueDraft));
        $pastDueResponse->assertOk();
        $pastDueResponse->assertSee('Tagihan draft belum siap dipublikasikan:');
        $pastDueResponse->assertSee('Tenggat pembayaran sudah melewati hari ini.');
        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled(?=\s|>|=)[^>]*>\s*Publikasikan Tagihan/s', $pastDueResponse->getContent());

        $this->actingAs($admin)
            ->get(route('admin.bills.show', $publishedBill))
            ->assertOk()
            ->assertDontSee('Publikasikan Tagihan')
            ->assertDontSee(route('admin.bills.publish', $publishedBill));

        $this->actingAs($admin)
            ->get(route('admin.bills.show', $cancelledBill))
            ->assertOk()
            ->assertDontSee('Publikasikan Tagihan')
            ->assertDontSee(route('admin.bills.publish', $cancelledBill));
    }
}
