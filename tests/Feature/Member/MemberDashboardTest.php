<?php

namespace Tests\Feature\Member;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_admin_and_inactive_user_cannot_access_member_dashboard(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveMemberUser = User::factory()->member()->inactive()->create();

        $this->get(route('member.dashboard'))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->get(route('member.dashboard'))
            ->assertForbidden();

        $this->actingAs($inactiveMemberUser)
            ->get(route('member.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_member_without_profile_or_with_inactive_membership_gets_ok_with_empty_zeroed_dashboard_and_notice(): void
    {
        $admin = User::factory()->admin()->create();

        // 1. User with role member and NO Member profile.
        $userWithoutProfile = User::factory()->member()->create(['is_active' => true]);

        $missingResponse = $this->actingAs($userWithoutProfile)
            ->get(route('member.dashboard'));

        $missingResponse->assertOk();
        $missingResponse->assertViewIs('member.dashboard');
        $missingResponse->assertViewHas('memberProfileStatus', 'missing');
        $missingResponse->assertViewHas('summary', [
            'unpaid_obligations_count' => 0,
            'unpaid_obligations_amount' => '0.00',
            'overdue_obligations_count' => 0,
            'due_soon_obligations_count' => 0,
            'pending_payments_count' => 0,
            'paid_obligations_count' => 0,
            'verified_paid_amount' => '0.00',
        ]);
        $this->assertCount(0, $missingResponse->viewData('priorityBills'));
        $this->assertCount(0, $missingResponse->viewData('recentPayments'));
        $missingResponse->assertSee('Data keanggotaan belum tersedia.');

        // 2. Active user with inactive Member profile (even if historical bills/payments exist).
        $userWithInactiveProfile = User::factory()->member()->create(['is_active' => true]);
        $inactiveMember = Member::factory()
            ->for($userWithInactiveProfile)
            ->inactive('2026-05-01')
            ->create();

        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Tagihan Historis Nonaktif',
            'amount' => 50000,
        ]);
        $obligation = BillMember::factory()->for($bill)->for($inactiveMember)->create(['status' => 'unpaid']);
        Payment::factory()->for($obligation)->pending()->create(['amount' => 50000]);

        $inactiveResponse = $this->actingAs($userWithInactiveProfile)
            ->get(route('member.dashboard'));

        $inactiveResponse->assertOk();
        $inactiveResponse->assertViewIs('member.dashboard');
        $inactiveResponse->assertViewHas('memberProfileStatus', 'inactive');
        $inactiveResponse->assertViewHas('summary', [
            'unpaid_obligations_count' => 0,
            'unpaid_obligations_amount' => '0.00',
            'overdue_obligations_count' => 0,
            'due_soon_obligations_count' => 0,
            'pending_payments_count' => 0,
            'paid_obligations_count' => 0,
            'verified_paid_amount' => '0.00',
        ]);
        $this->assertCount(0, $inactiveResponse->viewData('priorityBills'));
        $this->assertCount(0, $inactiveResponse->viewData('recentPayments'));
        $inactiveResponse->assertSee('Status keanggotaan tidak aktif.');
        $inactiveResponse->assertDontSee('Tagihan Historis Nonaktif');
    }

    public function test_member_dashboard_isolates_data_strictly_to_logged_in_member_and_ignores_member_id_query(): void
    {
        $reviewerAdmin = User::factory()->admin()->create(['name' => 'Bendahara Rahasia Admin']);

        $memberUserA = User::factory()->member()->create([
            'name' => 'Member Alpha',
            'password' => 'secret-alpha-pass',
            'remember_token' => 'SECRET_ALPHA_TOKEN',
        ]);
        $memberA = Member::factory()->for($memberUserA)->create(['membership_status' => 'active']);

        $memberUserB = User::factory()->member()->create([
            'name' => 'Member Beta Rahasia',
            'email' => 'beta-rahasia@kaskita.test',
        ]);
        $memberB = Member::factory()->for($memberUserB)->create(['membership_status' => 'active']);

        $billA = Bill::factory()->for($reviewerAdmin, 'creator')->published()->create([
            'title' => 'Iuran Milik Alpha',
            'amount' => 50000,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);
        $billB = Bill::factory()->for($reviewerAdmin, 'creator')->published()->create([
            'title' => 'Iuran Rahasia Beta',
            'amount' => 125000,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);

        $obligationA = BillMember::factory()->for($billA)->for($memberA)->create(['status' => 'unpaid']);
        Payment::factory()->for($obligationA)->rejected('Bukti alpha kurang jelas.', $reviewerAdmin)->create([
            'amount' => 50000,
            'proof_path' => 'payment-proofs/secret-alpha-proof.jpg',
        ]);

        $obligationB = BillMember::factory()->for($billB)->for($memberB)->create(['status' => 'unpaid']);
        Payment::factory()->for($obligationB)->pending()->create([
            'amount' => 125000,
            'proof_path' => 'payment-proofs/secret-beta-proof.jpg',
        ]);

        // Attempt to tamper with member_id query parameter.
        $response = $this->actingAs($memberUserA)
            ->get(route('member.dashboard', ['member_id' => $memberB->id]));

        $response->assertOk();
        $response->assertViewHas('summary', [
            'unpaid_obligations_count' => 1,
            'unpaid_obligations_amount' => '50000.00',
            'overdue_obligations_count' => 0,
            'due_soon_obligations_count' => 1,
            'pending_payments_count' => 0,
            'paid_obligations_count' => 0,
            'verified_paid_amount' => '0.00',
        ]);

        $response->assertSee('Iuran Milik Alpha');
        $response->assertDontSee('Iuran Rahasia Beta');
        $response->assertDontSee('Member Beta Rahasia');
        $response->assertDontSee('beta-rahasia@kaskita.test');
        $response->assertDontSee('Bendahara Rahasia Admin');
        $response->assertDontSee('secret-alpha-proof.jpg');
        $response->assertDontSee('secret-beta-proof.jpg');
        $response->assertDontSee('secret-alpha-pass');
        $response->assertDontSee($memberUserA->password);
        $response->assertDontSee('SECRET_ALPHA_TOKEN');
    }

    public function test_member_dashboard_calculates_kpis_due_date_boundaries_and_decimals_without_double_counting(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 10, 9, 0, 0));

            // 1. Overdue unpaid (today - 1 day) with 2 rejected + 1 pending payment.
            $overdueBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran Terlambat',
                'amount' => 50000.25,
                'due_date' => '2026-07-09',
            ]);
            $overdueObligation = BillMember::factory()->for($overdueBill)->for($member)->create(['status' => 'unpaid']);
            Payment::factory()->for($overdueObligation)->rejected('Buram 1.', $admin)->create(['amount' => 50000.25]);
            Payment::factory()->for($overdueObligation)->rejected('Buram 2.', $admin)->create(['amount' => 50000.25]);
            Payment::factory()->for($overdueObligation)->pending()->create(['amount' => 50000.25]);

            // 2. Due soon lower boundary (today).
            $dueTodayBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran Hari Ini',
                'amount' => 30000.50,
                'due_date' => '2026-07-10',
            ]);
            BillMember::factory()->for($dueTodayBill)->for($member)->create(['status' => 'unpaid']);

            // 3. Due soon upper boundary (today + 7 days inclusive).
            $dueInSevenDaysBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran 7 Hari Lagi',
                'amount' => 20000.25,
                'due_date' => '2026-07-17',
            ]);
            BillMember::factory()->for($dueInSevenDaysBill)->for($member)->create(['status' => 'unpaid']);

            // 4. Outside due soon boundary (today + 8 days).
            $dueInEightDaysBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran 8 Hari Lagi',
                'amount' => 40000.00,
                'due_date' => '2026-07-18',
            ]);
            BillMember::factory()->for($dueInEightDaysBill)->for($member)->create(['status' => 'unpaid']);

            // 5. Paid bill with past due date + 2 rejected + 1 verified must NOT count as overdue or double-count verified.
            $paidPastDueBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran Sudah Lunas',
                'amount' => 75000.75,
                'due_date' => '2026-07-01',
            ]);
            $paidObligation = BillMember::factory()->for($paidPastDueBill)->for($member)->paid()->create();
            Payment::factory()->for($paidObligation)->rejected('Salah rekening.', $admin)->create(['amount' => 75000.75]);
            Payment::factory()->for($paidObligation)->rejected('Foto terpotong.', $admin)->create(['amount' => 75000.75]);
            Payment::factory()->for($paidObligation)->verified($admin)->create(['amount' => 75000.75]);

            // 6. Cancelled BillMember on published bill must NOT be counted.
            $cancelledMemberBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Iuran Kewajiban Dibatalkan',
                'amount' => 99999,
                'due_date' => '2026-07-05',
            ]);
            BillMember::factory()->for($cancelledMemberBill)->for($member)->cancelled()->create();

            // 7. Draft and cancelled bills must NOT be counted.
            $draftBill = Bill::factory()->for($admin, 'creator')->create([
                'title' => 'Iuran Draft Admin',
                'amount' => 88888,
                'due_date' => '2026-07-05',
                'status' => 'draft',
            ]);
            $draftObligation = BillMember::factory()->for($draftBill)->for($member)->create(['status' => 'unpaid']);
            Payment::factory()->for($draftObligation)->pending()->create(['amount' => 88888]);

            $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
                'title' => 'Iuran Dibatalkan Admin',
                'amount' => 77777,
                'due_date' => '2026-07-05',
            ]);
            BillMember::factory()->for($cancelledBill)->for($member)->create(['status' => 'unpaid']);

            $response = $this->actingAs($memberUser)->get(route('member.dashboard'));

            $response->assertOk();
            $response->assertViewHas('memberProfileStatus', 'active');
            $response->assertViewHas('summary', [
                'unpaid_obligations_count' => 4,
                'unpaid_obligations_amount' => '140001.00',
                'overdue_obligations_count' => 1,
                'due_soon_obligations_count' => 2,
                'pending_payments_count' => 1,
                'paid_obligations_count' => 1,
                'verified_paid_amount' => '75000.75',
            ]);

            $response->assertSee('Total Rp 140.001');
            $response->assertSee('Terverifikasi Rp 75.000,75');
            $response->assertDontSee('Iuran Draft Admin');
            $response->assertDontSee('Iuran Dibatalkan Admin');
            $response->assertDontSee('Iuran Kewajiban Dibatalkan');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_member_dashboard_priority_bills_recent_payments_limits_ordering_links_and_empty_states(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        // 1. Empty state for active member with no bills or payments.
        $emptyResponse = $this->actingAs($memberUser)->get(route('member.dashboard'));
        $emptyResponse->assertOk();
        $emptyResponse->assertSee('Tidak ada tagihan yang perlu dibayar saat ini.');
        $emptyResponse->assertSee('Belum ada aktivitas pengajuan pembayaran.');
        $emptyResponse->assertSee(route('member.bills.index'));
        $emptyResponse->assertSee(route('member.payments.index'));

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 10, 9, 0, 0));

            // Create 7 unpaid published bills with distinct due dates + tie-breaker on 2026-07-08.
            // Create extra bills first so bill.id != bill_member.id to ensure select('bill_members.*') preserves exact BillMember IDs.
            Bill::factory()->for($admin, 'creator')->count(3)->create();

            $billSpecs = [
                1 => ['title' => 'Prioritas 01 Overdue A', 'due_date' => '2026-07-08'],
                2 => ['title' => 'Prioritas 02 Overdue B', 'due_date' => '2026-07-08'],
                3 => ['title' => 'Prioritas 03 Due Today', 'due_date' => '2026-07-10'],
                4 => ['title' => 'Prioritas 04 Due +7', 'due_date' => '2026-07-17'],
                5 => ['title' => 'Prioritas 05 Upcoming +10', 'due_date' => '2026-07-20'],
                6 => ['title' => 'Prioritas 06 Excluded +25', 'due_date' => '2026-07-25'],
                7 => ['title' => 'Prioritas 07 Excluded +30', 'due_date' => '2026-07-30'],
            ];

            $obligations = [];

            foreach ($billSpecs as $idx => $spec) {
                $bill = Bill::factory()->for($admin, 'creator')->published()->create([
                    'title' => $spec['title'],
                    'amount' => 25000,
                    'due_date' => $spec['due_date'],
                ]);
                $obligations[$idx] = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);
            }

            // Attach latest payment statuses across top priority bills + create 7 total payments to test limit 5 & ordering.
            $payments = [];
            $payments[1] = Payment::factory()->for($obligations[1])->rejected('Alasan 1.', $admin, Carbon::create(2026, 7, 1, 12, 0, 0))->create([
                'amount' => 25000,
                'created_at' => Carbon::create(2026, 7, 1, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 1, 12, 0, 0),
            ]);
            $payments[2] = Payment::factory()->for($obligations[2])->rejected('Alasan 2.', $admin, Carbon::create(2026, 7, 2, 12, 0, 0))->create([
                'amount' => 25000,
                'created_at' => Carbon::create(2026, 7, 2, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 2, 12, 0, 0),
            ]);
            $payments[3] = Payment::factory()->for($obligations[3])->pending()->create([
                'amount' => 25000,
                'created_at' => Carbon::create(2026, 7, 3, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 3, 9, 0, 0),
            ]);
            $payments[4] = Payment::factory()->for($obligations[4])->rejected('Alasan 4.', $admin, Carbon::create(2026, 7, 4, 12, 0, 0))->create([
                'amount' => 25000,
                'created_at' => Carbon::create(2026, 7, 4, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 4, 12, 0, 0),
            ]);
            $payments[5] = Payment::factory()->for($obligations[6])->rejected('Alasan 5.', $admin, Carbon::create(2026, 7, 5, 12, 0, 0))->create([
                'amount' => 25000,
                'created_at' => Carbon::create(2026, 7, 5, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 5, 12, 0, 0),
            ]);

            // Payments 6 and 7 share identical created_at to verify id DESC tie-breaker.
            $sameTime = Carbon::create(2026, 7, 6, 14, 0, 0);
            $payments[6] = Payment::factory()->for($obligations[7])->rejected('Alasan 6.', $admin, Carbon::create(2026, 7, 6, 15, 0, 0))->create([
                'amount' => 25000,
                'created_at' => $sameTime,
                'updated_at' => Carbon::create(2026, 7, 6, 15, 0, 0),
            ]);

            $paidBill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => 'Tagihan Lunas Terbaru',
                'amount' => 60000,
                'due_date' => '2026-07-09',
            ]);
            $paidObligation = BillMember::factory()->for($paidBill)->for($member)->paid()->create();
            $payments[7] = Payment::factory()->for($paidObligation)->verified($admin, Carbon::create(2026, 7, 6, 16, 0, 0))->create([
                'amount' => 60000,
                'created_at' => $sameTime,
                'updated_at' => Carbon::create(2026, 7, 6, 16, 0, 0),
            ]);

            $response = $this->actingAs($memberUser)->get(route('member.dashboard'));
            $response->assertOk();

            $priorityBills = $response->viewData('priorityBills');
            $this->assertCount(5, $priorityBills);
            $this->assertSame(
                [
                    $obligations[1]->id,
                    $obligations[2]->id,
                    $obligations[3]->id,
                    $obligations[4]->id,
                    $obligations[5]->id,
                ],
                $priorityBills->pluck('id')->all()
            );

            $recentPayments = $response->viewData('recentPayments');
            $this->assertCount(5, $recentPayments);
            $this->assertSame(
                [
                    $payments[7]->id,
                    $payments[6]->id,
                    $payments[5]->id,
                    $payments[4]->id,
                    $payments[3]->id,
                ],
                $recentPayments->pluck('id')->all()
            );

            // Priority bills table displays due indicators, latest payment statuses, and exact BillMember links.
            $response->assertSeeInOrder([
                route('member.bills.show', $obligations[1]),
                route('member.bills.show', $obligations[2]),
                route('member.bills.show', $obligations[3]),
                route('member.bills.show', $obligations[4]),
                route('member.bills.show', $obligations[5]),
            ]);
            $response->assertSee('Terlambat');
            $response->assertSee('Segera Jatuh Tempo');
            $response->assertSee('Jatuh Tempo Mendatang');
            $response->assertSee('Menunggu Verifikasi');
            $response->assertSee('Ditolak');
            $response->assertSee('Belum Mengirim Pembayaran');
            $response->assertSee('Terverifikasi');
            $response->assertSee('Tagihan Lunas Terbaru');
            $response->assertSee(route('member.bills.show', $paidObligation));
            $response->assertSee(route('member.bills.index'));
            $response->assertSee(route('member.payments.index'));
        } finally {
            Carbon::setTestNow();
        }
    }
}
