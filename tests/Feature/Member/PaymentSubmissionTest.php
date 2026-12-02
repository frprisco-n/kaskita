<?php

namespace Tests\Feature\Member;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_payment_model_relationships_factory_states_and_protected_columns(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 75000]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create();

        $rejectedPayment = Payment::factory()
            ->for($billMember)
            ->rejected('Foto bukti buram.', $admin)
            ->create([
                'amount' => 75000,
                'created_at' => Carbon::create(2026, 6, 1, 9, 0, 0),
                'updated_at' => Carbon::create(2026, 6, 1, 9, 0, 0),
            ]);

        $pendingPayment = Payment::factory()
            ->for($billMember)
            ->pending()
            ->create([
                'amount' => 75000,
                'created_at' => Carbon::create(2026, 6, 2, 10, 0, 0),
                'updated_at' => Carbon::create(2026, 6, 2, 10, 0, 0),
            ]);

        $verifiedBillMember = BillMember::factory()->for($bill)->paid()->create();
        $verifiedPayment = Payment::factory()
            ->for($verifiedBillMember)
            ->verified($admin)
            ->create(['amount' => 75000]);

        $this->assertSame([], (new Payment)->getFillable());
        $this->assertArrayNotHasKey('pending_bill_member_id', $pendingPayment->fresh()->toArray());
        $this->assertArrayNotHasKey('verified_bill_member_id', $verifiedPayment->fresh()->toArray());

        $this->assertTrue($pendingPayment->billMember->is($billMember));
        $this->assertNull($pendingPayment->reviewer);
        $this->assertNull($pendingPayment->reviewed_at);
        $this->assertNull($pendingPayment->rejection_reason);

        $this->assertTrue($rejectedPayment->reviewer->is($admin));
        $this->assertSame('rejected', $rejectedPayment->status);
        $this->assertSame('Foto bukti buram.', $rejectedPayment->rejection_reason);
        $this->assertNotNull($rejectedPayment->reviewed_at);

        $this->assertTrue($verifiedPayment->reviewer->is($admin));
        $this->assertSame('verified', $verifiedPayment->status);
        $this->assertNull($verifiedPayment->rejection_reason);
        $this->assertNotNull($verifiedPayment->reviewed_at);

        $this->assertCount(2, $billMember->payments);
        $this->assertTrue($billMember->latestPayment->is($pendingPayment));
        $this->assertCount(2, $admin->reviewedPayments);
    }

    public function test_database_enforces_unique_pending_and_verified_payments_while_allowing_multiple_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();

        $pendingObligation = BillMember::factory()->for($bill)->create();
        Payment::factory()->for($pendingObligation)->pending()->create();

        try {
            Payment::factory()->for($pendingObligation)->pending()->create();
            $this->fail('Expected QueryException for duplicate pending payment was not thrown.');
        } catch (QueryException) {
            $this->assertDatabaseCount('payments', 1);
        }

        $verifiedObligation = BillMember::factory()->for($bill)->paid()->create();
        Payment::factory()->for($verifiedObligation)->verified($admin)->create();

        try {
            Payment::factory()->for($verifiedObligation)->verified($admin)->create();
            $this->fail('Expected QueryException for duplicate verified payment was not thrown.');
        } catch (QueryException) {
            $this->assertSame(1, $verifiedObligation->payments()->count());
        }

        $resubmissionObligation = BillMember::factory()->for($bill)->create();
        Payment::factory()->for($resubmissionObligation)->rejected('Alasan pertama.', $admin)->create();
        Payment::factory()->for($resubmissionObligation)->rejected('Alasan kedua.', $admin)->create();
        Payment::factory()->for($resubmissionObligation)->pending()->create();

        $this->assertSame(3, $resubmissionObligation->payments()->count());
    }

    public function test_guest_admin_and_inactive_user_cannot_access_member_bill_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveMemberUser = User::factory()->member()->inactive()->create();
        $inactiveMember = Member::factory()->for($inactiveMemberUser)->inactive('2026-04-01')->create();

        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($inactiveMember)->create();

        $this->get(route('member.bills.index'))
            ->assertRedirect(route('login'));

        $this->get(route('member.bills.show', $billMember))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->get(route('member.bills.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('member.bills.show', $billMember))
            ->assertForbidden();

        $this->actingAs($inactiveMemberUser)
            ->get(route('member.bills.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactiveMemberUser)
            ->get(route('member.bills.show', $billMember))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_member_without_profile_or_with_inactive_membership_is_blocked_from_member_bill_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();

        $userWithoutMemberProfile = User::factory()->member()->create(['is_active' => true]);
        $otherBillMember = BillMember::factory()->for($bill)->create();

        $this->actingAs($userWithoutMemberProfile)
            ->get(route('member.bills.index'))
            ->assertForbidden();

        $this->actingAs($userWithoutMemberProfile)
            ->get(route('member.bills.show', $otherBillMember))
            ->assertForbidden();

        $activeUserWithInactiveMembership = User::factory()->member()->create(['is_active' => true]);
        $inactiveMemberRecord = Member::factory()
            ->for($activeUserWithInactiveMembership)
            ->inactive('2026-04-01')
            ->create();
        $ownBillMember = BillMember::factory()->for($bill)->for($inactiveMemberRecord)->create();

        $this->actingAs($activeUserWithInactiveMembership)
            ->get(route('member.bills.index'))
            ->assertForbidden();

        $this->actingAs($activeUserWithInactiveMembership)
            ->get(route('member.bills.show', $ownBillMember))
            ->assertForbidden();
    }

    public function test_member_dashboard_uses_member_layout_and_links_to_my_bills(): void
    {
        $memberUser = User::factory()->member()->create(['name' => 'Budi Anggota']);
        Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $this->actingAs($memberUser)
            ->get(route('member.dashboard'))
            ->assertOk()
            ->assertViewIs('member.dashboard')
            ->assertSee('Dashboard Anggota')
            ->assertSee('Budi Anggota')
            ->assertSee('Tagihan Saya')
            ->assertSee(route('member.bills.index'));
    }

    public function test_member_only_sees_own_published_bills_and_cannot_access_draft_cancelled_or_others_obligations(): void
    {
        $admin = User::factory()->admin()->create();

        $memberUserA = User::factory()->member()->create(['name' => 'Andi Satu']);
        $memberA = Member::factory()->for($memberUserA)->create(['membership_status' => 'active']);

        $memberUserB = User::factory()->member()->create(['name' => 'Citra Dua']);
        $memberB = Member::factory()->for($memberUserB)->create(['membership_status' => 'active']);

        $overduePublishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Lewat Tenggat',
            'amount' => 50000,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);
        $upcomingPublishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Menunggu Verifikasi',
            'amount' => 75000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $paidPublishedBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Sudah Lunas',
            'amount' => 100000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);
        $draftBill = Bill::factory()->for($admin, 'creator')->create([
            'title' => 'Draft Internal Admin',
            'status' => 'draft',
        ]);
        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create([
            'title' => 'Tagihan Dibatalkan Admin',
        ]);
        $otherMemberOnlyBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Tagihan Khusus Member B',
        ]);

        $memberAOverdueObligation = BillMember::factory()->for($overduePublishedBill)->for($memberA)->create();
        Payment::factory()->for($memberAOverdueObligation)->rejected('Bukti belum lengkap.', $admin)->create();

        $memberAUpcomingObligation = BillMember::factory()->for($upcomingPublishedBill)->for($memberA)->create();
        Payment::factory()->for($memberAUpcomingObligation)->pending()->create();

        $memberAPaidObligation = BillMember::factory()->for($paidPublishedBill)->for($memberA)->paid()->create();
        Payment::factory()->for($memberAPaidObligation)->verified($admin)->create();

        $memberADraftObligation = BillMember::factory()->for($draftBill)->for($memberA)->create();
        $memberACancelledObligation = BillMember::factory()->for($cancelledBill)->for($memberA)->create();

        $memberBPublishedObligation = BillMember::factory()->for($otherMemberOnlyBill)->for($memberB)->create();
        $memberBDraftObligation = BillMember::factory()->for($draftBill)->for($memberB)->create();

        $response = $this->actingAs($memberUserA)
            ->get(route('member.bills.index'));

        $response->assertOk();
        $response->assertViewIs('member.bills.index');
        $response->assertSee('Iuran Lewat Tenggat');
        $response->assertSee('Lewat Tenggat');
        $response->assertSee('Iuran Menunggu Verifikasi');
        $response->assertSee('Menunggu Verifikasi');
        $response->assertSee('Iuran Sudah Lunas');
        $response->assertSee('Terverifikasi');
        $response->assertSee('Ditolak');

        $response->assertDontSee('Draft Internal Admin');
        $response->assertDontSee('Tagihan Dibatalkan Admin');
        $response->assertDontSee('Tagihan Khusus Member B');
        $response->assertDontSee('Citra Dua');

        // Own draft and cancelled bills return 404.
        $this->actingAs($memberUserA)
            ->get(route('member.bills.show', $memberADraftObligation))
            ->assertNotFound();

        $this->actingAs($memberUserA)
            ->get(route('member.bills.show', $memberACancelledObligation))
            ->assertNotFound();

        // Other member's obligations always return 403 (IDOR protection).
        $this->actingAs($memberUserA)
            ->get(route('member.bills.show', $memberBPublishedObligation))
            ->assertForbidden();

        $this->actingAs($memberUserA)
            ->get(route('member.bills.show', $memberBDraftObligation))
            ->assertForbidden();

        // Nonexistent obligation returns 404.
        $this->actingAs($memberUserA)
            ->get('/member/bills/999999')
            ->assertNotFound();
    }

    public function test_member_bill_list_filters_by_status_and_handles_invalid_query_parameters(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $unpaidBill = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Tagihan Belum Lunas']);
        $paidBill = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Tagihan Sudah Lunas']);

        BillMember::factory()->for($unpaidBill)->for($member)->create(['status' => 'unpaid']);
        BillMember::factory()->for($paidBill)->for($member)->paid()->create();

        $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'unpaid']))
            ->assertOk()
            ->assertSee('Tagihan Belum Lunas')
            ->assertDontSee('Tagihan Sudah Lunas');

        $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'paid']))
            ->assertOk()
            ->assertSee('Tagihan Sudah Lunas')
            ->assertDontSee('Tagihan Belum Lunas');

        $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'unknown-status']))
            ->assertOk()
            ->assertSee('Tagihan Belum Lunas')
            ->assertSee('Tagihan Sudah Lunas');

        $this->actingAs($memberUser)
            ->get('/member/bills?status[]=unpaid')
            ->assertOk()
            ->assertSee('Tagihan Belum Lunas')
            ->assertSee('Tagihan Sudah Lunas');
    }

    public function test_member_bill_list_paginates_and_preserves_status_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        for ($i = 1; $i <= 12; $i++) {
            $bill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => sprintf('Tagihan Unpaid %02d', $i),
                'due_date' => now()->addDays($i)->toDateString(),
            ]);
            BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);
        }

        $paidBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Tagihan Paid Terpisah',
            'due_date' => now()->addDays(20)->toDateString(),
        ]);
        BillMember::factory()->for($paidBill)->for($member)->paid()->create();

        $pageOne = $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'unpaid']));

        $pageOne->assertOk();
        $pageOne->assertSee('Tagihan Unpaid 12');
        $pageOne->assertDontSee('Tagihan Unpaid 01');
        $pageOne->assertDontSee('Tagihan Paid Terpisah');
        $pageOne->assertSee('status=unpaid');

        $pageTwo = $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'unpaid', 'page' => 2]));

        $pageTwo->assertOk();
        $pageTwo->assertSee('Tagihan Unpaid 01');
        $pageTwo->assertSee('Tagihan Unpaid 02');
        $pageTwo->assertDontSee('Tagihan Unpaid 12');
        $pageTwo->assertDontSee('Tagihan Paid Terpisah');
    }

    public function test_member_bill_list_displays_empty_state_when_no_bills_match(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $this->actingAs($memberUser)
            ->get(route('member.bills.index'))
            ->assertOk()
            ->assertSee('Tidak ada tagihan yang ditemukan.')
            ->assertSee('Saat ini Anda belum memiliki kewajiban tagihan yang dipublikasikan.');

        $unpaidBill = Bill::factory()->for($admin, 'creator')->published()->create();
        BillMember::factory()->for($unpaidBill)->for($member)->create(['status' => 'unpaid']);

        $this->actingAs($memberUser)
            ->get(route('member.bills.index', ['status' => 'paid']))
            ->assertOk()
            ->assertSee('Tidak ada tagihan yang ditemukan.')
            ->assertSee('Coba ubah filter status kewajiban untuk melihat tagihan lainnya.');
    }

    public function test_member_bill_detail_displays_bill_info_ordered_payment_history_without_sensitive_data_or_upload_form(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Bendahara Utama']);
        $memberUser = User::factory()->member()->create([
            'name' => 'Dina Anggota',
            'email' => 'dina-private@kaskita.test',
            'password' => 'secret-member-pass',
            'remember_token' => 'SECRET_MEMBER_REMEMBER_TOKEN',
        ]);
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $otherUser = User::factory()->member()->create([
            'name' => 'Anggota Lain Rahasia',
            'email' => 'other-private@kaskita.test',
        ]);
        $otherMember = Member::factory()->for($otherUser)->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Kas Mei 2026',
            'description' => 'Iuran wajib bulanan operasional organisasi.',
            'amount' => 85000,
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);
        BillMember::factory()->for($bill)->for($otherMember)->create(['status' => 'paid']);

        Payment::factory()->for($billMember)->rejected('Foto bukti pertama buram.', $admin, Carbon::create(2026, 5, 1, 12, 0, 0))->create([
            'amount' => 85000,
            'proof_path' => 'payment-proofs/secret-internal-proof-1.jpg',
            'created_at' => Carbon::create(2026, 5, 1, 9, 0, 0),
            'updated_at' => Carbon::create(2026, 5, 1, 12, 0, 0),
        ]);

        Payment::factory()->for($billMember)->rejected('Nominal transfer tidak terlihat.', $admin, Carbon::create(2026, 5, 2, 13, 30, 0))->create([
            'amount' => 85000,
            'proof_path' => 'payment-proofs/secret-internal-proof-2.jpg',
            'created_at' => Carbon::create(2026, 5, 2, 10, 15, 0),
            'updated_at' => Carbon::create(2026, 5, 2, 13, 30, 0),
        ]);

        Payment::factory()->for($billMember)->pending()->create([
            'amount' => 85000,
            'proof_path' => 'payment-proofs/secret-internal-proof-3.jpg',
            'created_at' => Carbon::create(2026, 5, 3, 11, 45, 0),
            'updated_at' => Carbon::create(2026, 5, 3, 11, 45, 0),
        ]);

        $response = $this->actingAs($memberUser)
            ->get(route('member.bills.show', $billMember));

        $response->assertOk();
        $response->assertViewIs('member.bills.show');
        $response->assertSee('Iuran Kas Mei 2026');
        $response->assertSee('Iuran wajib bulanan operasional organisasi.');
        $response->assertSee('Rp 85.000');
        $response->assertSee('Lewat Tenggat');
        $response->assertSee('Belum Lunas');
        $response->assertSee('Menunggu Verifikasi');
        $response->assertSee('Foto bukti pertama buram.');
        $response->assertSee('Nominal transfer tidak terlihat.');
        $response->assertSeeInOrder([
            '03 May 2026 11:45',
            '02 May 2026 10:15',
            '01 May 2026 09:00',
        ]);

        // Stage 1 is strictly read-only (no upload form).
        $response->assertDontSee('type="file"', false);
        $response->assertDontSee('multipart/form-data', false);

        // Sensitive data must never be exposed.
        $response->assertDontSee('secret-internal-proof-1.jpg');
        $response->assertDontSee('secret-internal-proof-2.jpg');
        $response->assertDontSee('secret-internal-proof-3.jpg');
        $response->assertDontSee('secret-member-pass');
        $response->assertDontSee($memberUser->password);
        $response->assertDontSee('SECRET_MEMBER_REMEMBER_TOKEN');
        $response->assertDontSee('Anggota Lain Rahasia');
        $response->assertDontSee('other-private@kaskita.test');

        // Also verify detail page for a paid obligation with verified payment and an obligation with empty payment history.
        $paidBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Terverifikasi',
            'amount' => 60000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $paidBillMember = BillMember::factory()->for($paidBill)->for($member)->paid()->create();
        Payment::factory()->for($paidBillMember)->verified($admin, Carbon::create(2026, 5, 4, 15, 0, 0))->create([
            'amount' => 60000,
            'created_at' => Carbon::create(2026, 5, 4, 14, 0, 0),
        ]);

        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $paidBillMember))
            ->assertOk()
            ->assertSee('Iuran Terverifikasi')
            ->assertSee('Lunas')
            ->assertSee('Terverifikasi')
            ->assertSee('04 May 2026 15:00')
            ->assertDontSee('Lewat Tenggat');

        $emptyHistoryBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Tanpa Pengajuan',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $emptyHistoryObligation = BillMember::factory()->for($emptyHistoryBill)->for($member)->create();

        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $emptyHistoryObligation))
            ->assertOk()
            ->assertSee('Iuran Tanpa Pengajuan')
            ->assertSee('Belum Ada Pengajuan')
            ->assertSee('Belum ada pengajuan pembayaran.');
    }
}
