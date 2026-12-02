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

class PaymentHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_admin_inactive_user_and_invalid_member_profiles_cannot_access_payment_history(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveUser = User::factory()->member()->inactive()->create();
        $userWithoutProfile = User::factory()->member()->create(['is_active' => true]);

        $activeUserInactiveMember = User::factory()->member()->create(['is_active' => true]);
        Member::factory()->for($activeUserInactiveMember)->inactive('2026-05-01')->create();

        $this->get(route('member.payments.index'))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->get(route('member.payments.index'))
            ->assertForbidden();

        $this->actingAs($inactiveUser)
            ->get(route('member.payments.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($userWithoutProfile)
            ->get(route('member.payments.index'))
            ->assertForbidden();

        $this->actingAs($activeUserInactiveMember)
            ->get(route('member.payments.index'))
            ->assertForbidden();
    }

    public function test_member_only_sees_own_published_bill_payments_without_exposing_sensitive_data(): void
    {
        $reviewerAdmin = User::factory()->admin()->create(['name' => 'Bendahara Rahasia Admin']);

        $memberUserA = User::factory()->member()->create([
            'name' => 'Member A',
            'password' => 'secret-history-pass',
            'remember_token' => 'SECRET_HISTORY_REMEMBER_TOKEN',
        ]);
        $memberA = Member::factory()->for($memberUserA)->create(['membership_status' => 'active']);

        $memberUserB = User::factory()->member()->create([
            'name' => 'Member B Rahasia',
            'email' => 'member-b-rahasia@kaskita.test',
        ]);
        $memberB = Member::factory()->for($memberUserB)->create(['membership_status' => 'active']);

        $publishedBillA = Bill::factory()->for($reviewerAdmin, 'creator')->published()->create([
            'title' => 'Iuran Publik Member A',
            'amount' => 50000,
        ]);
        $draftBillA = Bill::factory()->for($reviewerAdmin, 'creator')->create([
            'title' => 'Iuran Draft Tersembunyi',
            'status' => 'draft',
        ]);
        $cancelledBillA = Bill::factory()->for($reviewerAdmin, 'creator')->cancelled()->create([
            'title' => 'Iuran Dibatalkan Tersembunyi',
        ]);
        $publishedBillB = Bill::factory()->for($reviewerAdmin, 'creator')->published()->create([
            'title' => 'Iuran Khusus Member B',
        ]);

        $obligationA = BillMember::factory()->for($publishedBillA)->for($memberA)->paid()->create();
        $draftObligationA = BillMember::factory()->for($draftBillA)->for($memberA)->create();
        $cancelledObligationA = BillMember::factory()->for($cancelledBillA)->for($memberA)->create();
        $obligationB = BillMember::factory()->for($publishedBillB)->for($memberB)->create();

        Payment::factory()->for($obligationA)->verified($reviewerAdmin)->create([
            'amount' => 50000,
            'proof_path' => 'payment-proofs/secret-proof-member-a.jpg',
        ]);
        Payment::factory()->for($draftObligationA)->pending()->create([
            'proof_path' => 'payment-proofs/secret-proof-draft.jpg',
        ]);
        Payment::factory()->for($cancelledObligationA)->pending()->create([
            'proof_path' => 'payment-proofs/secret-proof-cancelled.jpg',
        ]);
        Payment::factory()->for($obligationB)->pending()->create([
            'proof_path' => 'payment-proofs/secret-proof-member-b.jpg',
        ]);

        // Even if member_id query param is tampered, server strictly scopes to authenticated member.
        $response = $this->actingAs($memberUserA)
            ->get(route('member.payments.index', ['member_id' => $memberB->id]));

        $response->assertOk();
        $response->assertViewIs('member.payments.index');
        $response->assertSee('Iuran Publik Member A');

        $response->assertDontSee('Iuran Draft Tersembunyi');
        $response->assertDontSee('Iuran Dibatalkan Tersembunyi');
        $response->assertDontSee('Iuran Khusus Member B');
        $response->assertDontSee('Member B Rahasia');
        $response->assertDontSee('member-b-rahasia@kaskita.test');
        $response->assertDontSee('Bendahara Rahasia Admin');
        $response->assertDontSee('secret-proof-member-a.jpg');
        $response->assertDontSee('secret-proof-member-b.jpg');
        $response->assertDontSee('secret-history-pass');
        $response->assertDontSee($memberUserA->password);
        $response->assertDontSee('SECRET_HISTORY_REMEMBER_TOKEN');
    }

    public function test_member_payment_history_shows_all_attempts_in_deterministic_order_with_accurate_details_and_links(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Tidak Ditampilkan']);
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $resubmissionBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Bulanan Juli 2026',
            'amount' => 75000,
            'due_date' => '2026-07-25',
        ]);
        $verifiedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Bulanan Juni 2026',
            'amount' => 60000,
            'due_date' => '2026-06-25',
        ]);

        $resubmissionObligation = BillMember::factory()->for($resubmissionBill)->for($member)->create(['status' => 'unpaid']);
        $verifiedObligation = BillMember::factory()->for($verifiedBill)->for($member)->paid()->create();

        // Two payments with identical created_at to verify deterministic id DESC tie-breaker.
        $sameTimestamp = Carbon::create(2026, 7, 1, 9, 0, 0);

        $firstRejected = Payment::factory()
            ->for($resubmissionObligation)
            ->rejected('Foto bukti pertama buram.', $admin, Carbon::create(2026, 7, 1, 11, 0, 0))
            ->create([
                'amount' => 75000,
                'created_at' => $sameTimestamp,
                'updated_at' => Carbon::create(2026, 7, 1, 11, 0, 0),
            ]);

        $secondRejected = Payment::factory()
            ->for($resubmissionObligation)
            ->rejected('Nominal transfer kedua terpotong.', $admin, Carbon::create(2026, 7, 1, 12, 30, 0))
            ->create([
                'amount' => 75000,
                'created_at' => $sameTimestamp,
                'updated_at' => Carbon::create(2026, 7, 1, 12, 30, 0),
            ]);

        $verifiedPayment = Payment::factory()
            ->for($verifiedObligation)
            ->verified($admin, Carbon::create(2026, 7, 2, 15, 0, 0))
            ->create([
                'amount' => 60000,
                'created_at' => Carbon::create(2026, 7, 2, 10, 0, 0),
                'updated_at' => Carbon::create(2026, 7, 2, 15, 0, 0),
            ]);

        $latestPending = Payment::factory()
            ->for($resubmissionObligation)
            ->pending()
            ->create([
                'amount' => 75000,
                'created_at' => Carbon::create(2026, 7, 3, 8, 45, 0),
                'updated_at' => Carbon::create(2026, 7, 3, 8, 45, 0),
            ]);

        $response = $this->actingAs($memberUser)
            ->get(route('member.payments.index'));

        $response->assertOk();
        $response->assertSee('Riwayat Pembayaran');
        $response->assertSee('Iuran Bulanan Juli 2026');
        $response->assertSee('Iuran Bulanan Juni 2026');
        $response->assertSee('Rp 75.000');
        $response->assertSee('Rp 60.000');
        $response->assertSee('Menunggu Verifikasi');
        $response->assertSee('Terverifikasi');
        $response->assertSee('Ditolak');
        $response->assertSee('02 Jul 2026 15:00');
        $response->assertSee('Foto bukti pertama buram.');
        $response->assertSee('Nominal transfer kedua terpotong.');
        $response->assertDontSee('Admin Tidak Ditampilkan');

        // All 4 rows appear in strict created_at DESC, id DESC order.
        $response->assertSeeInOrder([
            route('member.payments.proof', $latestPending),
            route('member.payments.proof', $verifiedPayment),
            route('member.payments.proof', $secondRejected),
            route('member.payments.proof', $firstRejected),
        ]);

        // Bill detail links point to the right obligations.
        $response->assertSee(route('member.bills.show', $resubmissionObligation));
        $response->assertSee(route('member.bills.show', $verifiedObligation));

        // Read-only page has no file upload or admin mutation actions.
        $response->assertDontSee('type="file"', false);
        $response->assertDontSee('Verifikasi Pembayaran');
        $response->assertDontSee('Tolak Pembayaran');
    }

    public function test_member_payment_history_filters_by_status_searches_bill_title_and_handles_invalid_inputs(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $pendingBill = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Iuran 100% Kas_Khusus']);
        $verifiedBill = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Iuran 1000 KasXKhusus']);
        $rejectedBill = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Iuran Ditolak Agustus']);

        $pendingObligation = BillMember::factory()->for($pendingBill)->for($member)->create(['status' => 'unpaid']);
        $verifiedObligation = BillMember::factory()->for($verifiedBill)->for($member)->paid()->create();
        $rejectedObligation = BillMember::factory()->for($rejectedBill)->for($member)->create(['status' => 'unpaid']);

        Payment::factory()->for($pendingObligation)->pending()->create();
        Payment::factory()->for($verifiedObligation)->verified($admin)->create();
        Payment::factory()->for($rejectedObligation)->rejected('Bukti tidak valid.', $admin)->create();

        // Default shows all statuses.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index'))
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertSee('Iuran 1000 KasXKhusus')
            ->assertSee('Iuran Ditolak Agustus');

        // Filter pending.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertDontSee('Iuran 1000 KasXKhusus')
            ->assertDontSee('Iuran Ditolak Agustus');

        // Filter verified.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'verified']))
            ->assertOk()
            ->assertSee('Iuran 1000 KasXKhusus')
            ->assertDontSee('Iuran 100% Kas_Khusus')
            ->assertDontSee('Iuran Ditolak Agustus');

        // Filter rejected.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Iuran Ditolak Agustus')
            ->assertDontSee('Iuran 100% Kas_Khusus')
            ->assertDontSee('Iuran 1000 KasXKhusus');

        // Invalid status and non-string array query inputs fall back safely to all.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'invalid-status']))
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertSee('Iuran 1000 KasXKhusus')
            ->assertSee('Iuran Ditolak Agustus');

        $this->actingAs($memberUser)
            ->get('/member/payments?status[]=pending&search[]=Agustus')
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertSee('Iuran 1000 KasXKhusus')
            ->assertSee('Iuran Ditolak Agustus');

        // Search treats % and _ wildcards literally.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['search' => '100% Kas_Khusus']))
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertDontSee('Iuran 1000 KasXKhusus')
            ->assertDontSee('Iuran Ditolak Agustus');
    }

    public function test_member_payment_history_paginates_preserving_query_parameters_and_renders_empty_states(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        // Empty state with no history at all.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index'))
            ->assertOk()
            ->assertSee('Tidak ada riwayat pembayaran yang ditemukan.')
            ->assertSee('Anda belum memiliki riwayat pengajuan pembayaran.');

        for ($i = 1; $i <= 12; $i++) {
            $bill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => sprintf('Tagihan Riwayat %02d', $i),
            ]);
            $obligation = BillMember::factory()->for($bill)->for($member)->paid()->create();
            Payment::factory()->for($obligation)->verified($admin)->create([
                'created_at' => Carbon::create(2026, 7, $i, 10, 0, 0),
                'updated_at' => Carbon::create(2026, 7, $i, 10, 0, 0),
            ]);
        }

        // Filtered empty state when status does not match.
        $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Tidak ada riwayat pembayaran yang ditemukan.')
            ->assertSee('Coba ubah kata kunci pencarian atau filter status pengajuan pembayaran.');

        $pageOne = $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'verified', 'search' => 'Riwayat']));
        $pageOne->assertOk();
        $pageOne->assertSee('Tagihan Riwayat 12');
        $pageOne->assertDontSee('Tagihan Riwayat 01');
        $pageOne->assertSee('status=verified');
        $pageOne->assertSee('search=Riwayat');

        $pageTwo = $this->actingAs($memberUser)
            ->get(route('member.payments.index', ['status' => 'verified', 'search' => 'Riwayat', 'page' => 2]));
        $pageTwo->assertOk();
        $pageTwo->assertSee('Tagihan Riwayat 01');
        $pageTwo->assertSee('Tagihan Riwayat 02');
        $pageTwo->assertDontSee('Tagihan Riwayat 12');
    }

    public function test_member_navigation_and_dashboard_link_to_payment_history(): void
    {
        $memberUser = User::factory()->member()->create();
        Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $this->actingAs($memberUser)
            ->get(route('member.dashboard'))
            ->assertOk()
            ->assertSee('Riwayat Pembayaran')
            ->assertSee('Lihat Riwayat Pembayaran')
            ->assertSee(route('member.payments.index'));

        $this->actingAs($memberUser)
            ->get(route('member.bills.index'))
            ->assertOk()
            ->assertSee('Riwayat Pembayaran')
            ->assertSee(route('member.payments.index'));
    }
}
