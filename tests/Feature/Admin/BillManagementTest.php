<?php

namespace Tests\Feature\Admin;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
