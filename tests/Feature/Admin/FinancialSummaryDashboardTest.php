<?php

namespace Tests\Feature\Admin;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinancialSummaryDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_member_and_inactive_admin_cannot_access_admin_dashboard_or_financial_summary(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $memberUser = User::factory()->member()->create();
        Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        // Guest.
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.financial-summary.index'))->assertRedirect(route('login'));

        // Active member.
        $this->actingAs($memberUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($memberUser)->get(route('admin.financial-summary.index'))->assertForbidden();

        // Inactive admin.
        $this->actingAs($inactiveAdmin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactiveAdmin)
            ->get(route('admin.financial-summary.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Active admin.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.financial-summary.index'))->assertOk();
    }

    public function test_admin_dashboard_renders_empty_state_and_navigation_cards_when_no_data_exists(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewIs('admin.dashboard');
        $response->assertViewHas('summary', [
            'active_members_count' => 0,
            'total_members_count' => 0,
            'active_bills_count' => 0,
            'unpaid_obligations_count' => 0,
            'unpaid_obligations_amount' => '0.00',
            'pending_payments_count' => 0,
            'verified_payments_count' => 0,
            'verified_income_amount' => '0.00',
        ]);

        $response->assertSee('Tidak ada pembayaran yang menunggu verifikasi.');
        $response->assertSee('Keuangan');
        $response->assertSee('Manajemen Anggota');
        $response->assertSee('Manajemen Tagihan');
        $response->assertSee('Verifikasi Pembayaran');
        $response->assertSee('Ringkasan Keuangan');
        $response->assertSee(route('admin.members.index'));
        $response->assertSee(route('admin.bills.index'));
        $response->assertSee(route('admin.payments.index'));
        $response->assertSee(route('admin.financial-summary.index'));
    }

    public function test_admin_dashboard_calculates_five_kpis_accurately_and_excludes_admins_drafts_cancelled_and_unverified_payments(): void
    {
        $admin = User::factory()->admin()->create();
        $secondAdmin = User::factory()->admin()->create();
        // Edge-case guard: even if an admin user had a Member row, it must never be counted as a member.
        Member::factory()->for($secondAdmin)->create(['membership_status' => 'active']);

        $activeUserOne = User::factory()->member()->create([
            'name' => 'Anggota Aktif Satu',
            'password' => 'secret-dashboard-pass',
            'remember_token' => 'SECRET_DASHBOARD_TOKEN',
        ]);
        $activeMemberOne = Member::factory()->for($activeUserOne)->create(['membership_status' => 'active']);

        $activeUserTwo = User::factory()->member()->create(['name' => 'Anggota Aktif Dua']);
        $activeMemberTwo = Member::factory()->for($activeUserTwo)->create(['membership_status' => 'active']);

        $inactiveUser = User::factory()->member()->inactive()->create(['name' => 'Anggota Nonaktif']);
        $inactiveMember = Member::factory()->for($inactiveUser)->inactive('2026-05-01')->create();

        $publishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Publikasi',
            'amount' => 50000.50,
        ]);
        $draftBill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Iuran Draft',
            'amount' => 99999,
            'status' => 'draft',
        ]);
        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
            'title' => 'Iuran Dibatalkan',
            'amount' => 88888,
        ]);

        // Unpaid obligation with multiple rejected + 1 pending submission must count once and add 0 verified income.
        $unpaidWithSubmissions = BillMember::factory()->for($publishedBill)->for($activeMemberOne)->create(['status' => 'unpaid']);
        Payment::factory()->for($unpaidWithSubmissions)->rejected('Buram 1.', $admin)->create([
            'amount' => 50000.50,
            'proof_path' => 'payment-proofs/secret-rej-1.jpg',
        ]);
        Payment::factory()->for($unpaidWithSubmissions)->rejected('Buram 2.', $admin)->create([
            'amount' => 50000.50,
            'proof_path' => 'payment-proofs/secret-rej-2.jpg',
        ]);
        Payment::factory()->for($unpaidWithSubmissions)->pending()->create([
            'amount' => 50000.50,
            'proof_path' => 'payment-proofs/secret-pending.jpg',
        ]);

        // Second unpaid obligation without any payment submission.
        BillMember::factory()->for($publishedBill)->for($activeMemberTwo)->create(['status' => 'unpaid']);

        // Historical verified payment from a now-inactive member must still count as verified income.
        $inactivePaidObligation = BillMember::factory()->for($publishedBill)->for($inactiveMember)->paid()->create();
        Payment::factory()->for($inactivePaidObligation)->verified($admin)->create([
            'amount' => 50000.50,
            'proof_path' => 'payment-proofs/secret-verified.jpg',
        ]);

        // Draft and cancelled obligations must not count in active bills or unpaid obligations.
        BillMember::factory()->for($draftBill)->for($activeMemberOne)->create(['status' => 'unpaid']);
        BillMember::factory()->for($cancelledBill)->for($activeMemberOne)->create(['status' => 'unpaid']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewHas('summary', [
            'active_members_count' => 2,
            'total_members_count' => 3,
            'active_bills_count' => 1,
            'unpaid_obligations_count' => 2,
            'unpaid_obligations_amount' => '100001.00',
            'pending_payments_count' => 1,
            'verified_payments_count' => 1,
            'verified_income_amount' => '50000.50',
        ]);

        $response->assertSee('dari 3 total anggota');
        $response->assertSee('Total Rp 100.001');
        $response->assertSee('Rp 50.000,50');
        $response->assertSee('1 transaksi terverifikasi');

        $response->assertDontSee('secret-dashboard-pass');
        $response->assertDontSee($activeUserOne->password);
        $response->assertDontSee('SECRET_DASHBOARD_TOKEN');
        $response->assertDontSee('secret-pending.jpg');
        $response->assertDontSee('secret-verified.jpg');
    }

    public function test_admin_dashboard_shows_at_most_five_newest_pending_payments_in_deterministic_order(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Antrean',
            'amount' => 40000,
        ]);

        $createdPending = [];

        for ($i = 1; $i <= 7; $i++) {
            $user = User::factory()->member()->create(['name' => sprintf('Anggota Pending %02d', $i)]);
            $member = Member::factory()->for($user)->create(['member_number' => sprintf('MBR-P-%02d', $i)]);
            $obligation = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

            // Give items 6 and 7 the same timestamp to verify id DESC tie-breaker.
            $timestamp = $i >= 6
                ? Carbon::create(2026, 8, 6, 10, 0, 0)
                : Carbon::create(2026, 8, $i, 10, 0, 0);

            $createdPending[$i] = Payment::factory()->for($obligation)->pending()->create([
                'amount' => 40000,
                'proof_path' => sprintf('payment-proofs/secret-queue-%02d.jpg', $i),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        // Non-pending payments must never appear in the pending preview table.
        $verifiedUser = User::factory()->member()->create(['name' => 'Anggota Sudah Verified']);
        $verifiedMember = Member::factory()->for($verifiedUser)->create();
        $verifiedObligation = BillMember::factory()->for($bill)->for($verifiedMember)->paid()->create();
        Payment::factory()->for($verifiedObligation)->verified($admin)->create([
            'created_at' => Carbon::create(2026, 8, 10, 10, 0, 0),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeInOrder([
            route('admin.payments.show', $createdPending[7]),
            route('admin.payments.show', $createdPending[6]),
            route('admin.payments.show', $createdPending[5]),
            route('admin.payments.show', $createdPending[4]),
            route('admin.payments.show', $createdPending[3]),
        ]);

        $response->assertSee('Anggota Pending 07');
        $response->assertSee('MBR-P-07');
        $response->assertDontSee('Anggota Pending 02');
        $response->assertDontSee('Anggota Pending 01');
        $response->assertDontSee('Anggota Sudah Verified');
        $response->assertDontSee('secret-queue-07.jpg');
    }

    public function test_financial_summary_calculates_global_kpis_and_per_bill_breakdown_without_double_counting(): void
    {
        $admin = User::factory()->admin()->create();

        $activeMemberOne = Member::factory()->create(['membership_status' => 'active']);
        $inactiveMember = Member::factory()->inactive('2026-04-01')->create();
        $cancelledRecipientMember = Member::factory()->create(['membership_status' => 'active']);

        $billA = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Juli 2026',
            'amount' => 75000.25,
            'due_date' => '2026-07-25',
        ]);
        $billBNoPayments = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Agustus 2026',
            'amount' => 120000.50,
            'due_date' => '2026-08-25',
        ]);
        $draftBill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Iuran Draft Rahasia',
            'amount' => 500000,
            'status' => 'draft',
        ]);
        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
            'title' => 'Iuran Dibatalkan',
            'amount' => 300000,
        ]);

        // Bill A, Member 1 (unpaid): 2 rejected + 1 pending must NOT multiply target/unpaid or add verified income.
        $billAUnpaid = BillMember::factory()->for($billA)->for($activeMemberOne)->create(['status' => 'unpaid']);
        Payment::factory()->for($billAUnpaid)->rejected('Alasan 1.', $admin)->create(['amount' => 75000.25]);
        Payment::factory()->for($billAUnpaid)->rejected('Alasan 2.', $admin)->create(['amount' => 75000.25]);
        Payment::factory()->for($billAUnpaid)->pending()->create(['amount' => 75000.25]);

        // Bill A, Inactive Member (paid): 2 rejected + 1 verified must count exactly once.
        $billAPaid = BillMember::factory()->for($billA)->for($inactiveMember)->paid()->create();
        Payment::factory()->for($billAPaid)->rejected('Foto kabur 1.', $admin)->create(['amount' => 75000.25]);
        Payment::factory()->for($billAPaid)->rejected('Foto kabur 2.', $admin)->create(['amount' => 75000.25]);
        Payment::factory()->for($billAPaid)->verified($admin)->create(['amount' => 75000.25]);

        // Bill A, Cancelled BillMember: excluded from recipients, target, and unpaid.
        BillMember::factory()->for($billA)->for($cancelledRecipientMember)->cancelled()->create();

        // Bill B (published, zero payments): must still appear with Rp 0 verified income.
        BillMember::factory()->for($billBNoPayments)->for($activeMemberOne)->create(['status' => 'unpaid']);

        // Draft and cancelled bill obligations: excluded from summary & table.
        BillMember::factory()->for($draftBill)->for($activeMemberOne)->create(['status' => 'unpaid']);
        BillMember::factory()->for($cancelledBill)->for($activeMemberOne)->create(['status' => 'unpaid']);

        $response = $this->actingAs($admin)->get(route('admin.financial-summary.index'));

        $response->assertOk();
        $response->assertViewIs('admin.financial-summary.index');
        $response->assertViewHas('summary', [
            'total_target_amount' => '270001.00',
            'total_verified_income' => '75000.25',
            'verified_payments_count' => 1,
            'total_unpaid_amount' => '195000.75',
            'unpaid_obligations_count' => 2,
            'paid_obligations_count' => 1,
        ]);

        $bills = $response->viewData('bills');
        $this->assertCount(2, $bills);

        // Ordered by due_date DESC: Bill B (Aug) first, then Bill A (Jul).
        $rowB = $bills->items()[0];
        $rowA = $bills->items()[1];

        $this->assertSame($billBNoPayments->id, $rowB->id);
        $this->assertSame(1, (int) $rowB->recipients_count);
        $this->assertSame(0, (int) $rowB->paid_count);
        $this->assertSame(1, (int) $rowB->unpaid_count);
        $this->assertSame('120000.50', (string) $rowB->target_amount);
        $this->assertSame('0.00', (string) $rowB->verified_income);
        $this->assertSame('120000.50', (string) $rowB->unpaid_amount);

        $this->assertSame($billA->id, $rowA->id);
        $this->assertSame(2, (int) $rowA->recipients_count);
        $this->assertSame(1, (int) $rowA->paid_count);
        $this->assertSame(1, (int) $rowA->unpaid_count);
        $this->assertSame('150000.50', (string) $rowA->target_amount);
        $this->assertSame('75000.25', (string) $rowA->verified_income);
        $this->assertSame('75000.25', (string) $rowA->unpaid_amount);

        $response->assertSee('Iuran Juli 2026');
        $response->assertSee('Iuran Agustus 2026');
        $response->assertSee(route('admin.bills.show', $billA));
        $response->assertSee(route('admin.bills.show', $billBNoPayments));
        $response->assertSee('Rp 270.001');
        $response->assertSee('Rp 75.000,25');
        $response->assertSee('Rp 195.000,75');
        $response->assertDontSee('Iuran Draft Rahasia');
        $response->assertDontSee('Iuran Dibatalkan');
    }

    public function test_financial_summary_paginates_ten_per_page_preserving_global_kpis_and_renders_empty_state(): void
    {
        $admin = User::factory()->admin()->create();
        $member = Member::factory()->create(['membership_status' => 'active']);

        // Empty state when no published bills exist.
        $this->actingAs($admin)
            ->get(route('admin.financial-summary.index'))
            ->assertOk()
            ->assertSee('Belum ada tagihan yang dipublikasikan.')
            ->assertViewHas('summary', [
                'total_target_amount' => '0.00',
                'total_verified_income' => '0.00',
                'verified_payments_count' => 0,
                'total_unpaid_amount' => '0.00',
                'unpaid_obligations_count' => 0,
                'paid_obligations_count' => 0,
            ]);

        for ($i = 1; $i <= 12; $i++) {
            $bill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => sprintf('Tagihan Keuangan %02d', $i),
                'amount' => 10000,
                'due_date' => Carbon::create(2026, 1, $i)->toDateString(),
            ]);

            if ($i <= 2) {
                $paidObligation = BillMember::factory()->for($bill)->for($member)->paid()->create();
                Payment::factory()->for($paidObligation)->verified($admin)->create(['amount' => 10000]);
            } else {
                BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);
            }
        }

        $expectedGlobalSummary = [
            'total_target_amount' => '120000.00',
            'total_verified_income' => '20000.00',
            'verified_payments_count' => 2,
            'total_unpaid_amount' => '100000.00',
            'unpaid_obligations_count' => 10,
            'paid_obligations_count' => 2,
        ];

        $pageOne = $this->actingAs($admin)->get(route('admin.financial-summary.index'));
        $pageOne->assertOk();
        $pageOne->assertViewHas('summary', $expectedGlobalSummary);
        $this->assertCount(10, $pageOne->viewData('bills'));
        $pageOne->assertSee('Tagihan Keuangan 12');
        $pageOne->assertDontSee('Tagihan Keuangan 01');

        // Page 2 displays the remaining 2 bills while top KPIs remain global across all 12 bills.
        $pageTwo = $this->actingAs($admin)->get(route('admin.financial-summary.index', ['page' => 2]));
        $pageTwo->assertOk();
        $pageTwo->assertViewHas('summary', $expectedGlobalSummary);
        $this->assertCount(2, $pageTwo->viewData('bills'));
        $pageTwo->assertSee('Tagihan Keuangan 01');
        $pageTwo->assertSee('Tagihan Keuangan 02');
        $pageTwo->assertDontSee('Tagihan Keuangan 12');
    }

    public function test_core_workflow_from_draft_to_verified_updates_dashboard_and_financial_summary_live(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        // 1. Create draft bill.
        $this->actingAs($admin)
            ->post(route('admin.bills.store'), [
                'title' => 'Iuran Alur Penuh',
                'description' => 'Pengujian alur lengkap dari draft sampai verifikasi.',
                'amount' => '65000.50',
                'due_date' => now()->addDays(10)->toDateString(),
                'member_ids' => [$member->id],
            ])
            ->assertRedirect();

        $bill = Bill::query()->firstOrFail();
        $billMember = BillMember::query()->firstOrFail();

        // Draft bill must not appear in dashboard active bills or financial summary.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('summary', [
                'active_members_count' => 1,
                'total_members_count' => 1,
                'active_bills_count' => 0,
                'unpaid_obligations_count' => 0,
                'unpaid_obligations_amount' => '0.00',
                'pending_payments_count' => 0,
                'verified_payments_count' => 0,
                'verified_income_amount' => '0.00',
            ]);

        // 2. Publish bill.
        $this->actingAs($admin)
            ->patch(route('admin.bills.publish', $bill))
            ->assertRedirect(route('admin.bills.show', $bill));

        $this->actingAs($admin)->get(route('admin.financial-summary.index'))
            ->assertOk()
            ->assertViewHas('summary', [
                'total_target_amount' => '65000.50',
                'total_verified_income' => '0.00',
                'verified_payments_count' => 0,
                'total_unpaid_amount' => '65000.50',
                'unpaid_obligations_count' => 1,
                'paid_obligations_count' => 0,
            ]);

        // 3. Member submits payment proof (pending).
        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), [
                'proof' => UploadedFile::fake()->image('attempt-1.jpg'),
            ])
            ->assertRedirect(route('member.bills.show', $billMember));

        $firstPayment = Payment::query()->firstOrFail();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('summary', [
                'active_members_count' => 1,
                'total_members_count' => 1,
                'active_bills_count' => 1,
                'unpaid_obligations_count' => 1,
                'unpaid_obligations_amount' => '65000.50',
                'pending_payments_count' => 1,
                'verified_payments_count' => 0,
                'verified_income_amount' => '0.00',
            ]);

        // 4. Admin rejects first payment.
        $this->actingAs($admin)
            ->patch(route('admin.payments.reject', $firstPayment), [
                'rejection_reason' => 'Foto bukti pertama kurang jelas.',
            ])
            ->assertRedirect(route('admin.payments.show', $firstPayment));

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('summary', [
                'active_members_count' => 1,
                'total_members_count' => 1,
                'active_bills_count' => 1,
                'unpaid_obligations_count' => 1,
                'unpaid_obligations_amount' => '65000.50',
                'pending_payments_count' => 0,
                'verified_payments_count' => 0,
                'verified_income_amount' => '0.00',
            ]);

        // 5. Member resubmits payment proof (pending).
        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), [
                'proof' => UploadedFile::fake()->image('attempt-2.jpg'),
            ])
            ->assertRedirect(route('member.bills.show', $billMember));

        $secondPayment = Payment::query()->where('status', 'pending')->firstOrFail();

        // 6. Admin verifies resubmitted payment.
        $this->actingAs($admin)
            ->patch(route('admin.payments.verify', $secondPayment))
            ->assertRedirect(route('admin.payments.show', $secondPayment));

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('summary', [
                'active_members_count' => 1,
                'total_members_count' => 1,
                'active_bills_count' => 1,
                'unpaid_obligations_count' => 0,
                'unpaid_obligations_amount' => '0.00',
                'pending_payments_count' => 0,
                'verified_payments_count' => 1,
                'verified_income_amount' => '65000.50',
            ]);

        $this->actingAs($admin)->get(route('admin.financial-summary.index'))
            ->assertOk()
            ->assertViewHas('summary', [
                'total_target_amount' => '65000.50',
                'total_verified_income' => '65000.50',
                'verified_payments_count' => 1,
                'total_unpaid_amount' => '0.00',
                'unpaid_obligations_count' => 0,
                'paid_obligations_count' => 1,
            ]);
    }
}
