<?php

namespace Tests\Feature\Member;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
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

    public function test_member_can_upload_jpg_png_and_pdf_payment_proofs_including_overdue_obligations(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $overdueBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'amount' => 50000,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
        $pngBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'amount' => 75000.50,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $pdfBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'amount' => 100000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $jpgObligation = BillMember::factory()->for($overdueBill)->for($member)->create(['status' => 'unpaid']);
        $pngObligation = BillMember::factory()->for($pngBill)->for($member)->create(['status' => 'unpaid']);
        $pdfObligation = BillMember::factory()->for($pdfBill)->for($member)->create(['status' => 'unpaid']);

        $jpgFile = UploadedFile::fake()->image('nama-asli-rahasia.jpg', 400, 300);
        $pngFile = UploadedFile::fake()->image('struk-transfer.png', 400, 300);
        $pdfFile = UploadedFile::fake()->createWithContent(
            'kwitansi-iuran.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"
        );

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $jpgObligation), ['proof' => $jpgFile])
            ->assertRedirect(route('member.bills.show', $jpgObligation))
            ->assertSessionHas('status', 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi administrator.')
            ->assertSessionMissing('error');

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $pngObligation), ['proof' => $pngFile])
            ->assertRedirect(route('member.bills.show', $pngObligation))
            ->assertSessionHas('status');

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $pdfObligation), ['proof' => $pdfFile])
            ->assertRedirect(route('member.bills.show', $pdfObligation))
            ->assertSessionHas('status');

        $jpgPayment = $jpgObligation->payments()->firstOrFail();
        $pngPayment = $pngObligation->payments()->firstOrFail();
        $pdfPayment = $pdfObligation->payments()->firstOrFail();

        $this->assertSame('unpaid', $jpgObligation->fresh()->status);
        $this->assertSame('unpaid', $pngObligation->fresh()->status);
        $this->assertSame('unpaid', $pdfObligation->fresh()->status);

        $this->assertSame('50000.00', $jpgPayment->amount);
        $this->assertSame('pending', $jpgPayment->status);
        $this->assertNull($jpgPayment->reviewed_by);
        $this->assertNull($jpgPayment->reviewed_at);
        $this->assertNull($jpgPayment->rejection_reason);
        $this->assertMatchesRegularExpression(
            '/^payment-proofs\/bill-member-'.$jpgObligation->id.'\/[0-9a-f-]{36}\.jpg$/',
            $jpgPayment->proof_path
        );
        $this->assertStringNotContainsString('nama-asli-rahasia', $jpgPayment->proof_path);

        $this->assertSame('75000.50', $pngPayment->amount);
        $this->assertSame('pending', $pngPayment->status);
        $this->assertMatchesRegularExpression(
            '/^payment-proofs\/bill-member-'.$pngObligation->id.'\/[0-9a-f-]{36}\.png$/',
            $pngPayment->proof_path
        );

        $this->assertSame('100000.00', $pdfPayment->amount);
        $this->assertSame('pending', $pdfPayment->status);
        $this->assertMatchesRegularExpression(
            '/^payment-proofs\/bill-member-'.$pdfObligation->id.'\/[0-9a-f-]{36}\.pdf$/',
            $pdfPayment->proof_path
        );

        Storage::disk('local')->assertExists($jpgPayment->proof_path);
        Storage::disk('local')->assertExists($pngPayment->proof_path);
        Storage::disk('local')->assertExists($pdfPayment->proof_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_payment_submission_ignores_malicious_payload_fields(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'amount' => 85000,
        ]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);
        $otherBillMember = BillMember::factory()->for($bill)->create(['status' => 'unpaid']);

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), [
                'proof' => UploadedFile::fake()->image('bukti.jpg', 200, 200),
                'bill_member_id' => $otherBillMember->id,
                'amount' => 1,
                'status' => 'verified',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->toDateTimeString(),
                'rejection_reason' => 'Manipulasi alasan',
                'proof_path' => '../etc/passwd',
            ])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHas('status');

        $payment = Payment::query()->firstOrFail();

        $this->assertSame($billMember->id, $payment->bill_member_id);
        $this->assertSame('85000.00', $payment->amount);
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertNull($payment->reviewed_at);
        $this->assertNull($payment->rejection_reason);
        $this->assertStringStartsWith('payment-proofs/bill-member-'.$billMember->id.'/', $payment->proof_path);
        $this->assertSame('unpaid', $billMember->fresh()->status);
    }

    public function test_payment_submission_rejects_missing_invalid_spoofed_and_oversized_files_and_accepts_10mb(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        // Missing file.
        $this->actingAs($memberUser)
            ->from(route('member.bills.show', $billMember))
            ->post(route('member.bills.payments.store', $billMember), [])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHasErrors('proof');

        // Non-file string input.
        $this->actingAs($memberUser)
            ->from(route('member.bills.show', $billMember))
            ->post(route('member.bills.payments.store', $billMember), ['proof' => 'not-a-file'])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHasErrors('proof');

        // SVG, TXT, PHP, and MIME-spoofed files.
        $invalidFiles = [
            UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('notes.txt', 'plain text receipt'),
            UploadedFile::fake()->createWithContent('shell.php', '<?php echo "evil"; ?>'),
            UploadedFile::fake()->createWithContent('spoofed-php.jpg', '<?php echo "evil"; ?>'),
            UploadedFile::fake()->createWithContent('spoofed-svg.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('spoofed-text.pdf', 'This is not a real PDF document'),
        ];

        foreach ($invalidFiles as $invalidFile) {
            $this->actingAs($memberUser)
                ->from(route('member.bills.show', $billMember))
                ->post(route('member.bills.payments.store', $billMember), ['proof' => $invalidFile])
                ->assertRedirect(route('member.bills.show', $billMember))
                ->assertSessionHasErrors('proof');
        }

        // Oversized file (> 10 MB = 10241 KB).
        $pdfHeader = "%PDF-1.4\n";
        $oversizedPdf = UploadedFile::fake()->createWithContent(
            'too-large.pdf',
            $pdfHeader.str_repeat('0', (10241 * 1024) - strlen($pdfHeader))
        );

        $this->actingAs($memberUser)
            ->from(route('member.bills.show', $billMember))
            ->post(route('member.bills.payments.store', $billMember), ['proof' => $oversizedPdf])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHasErrors('proof');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Exact 10 MB (10240 KB) valid PDF must be accepted.
        $exact10MbPdf = UploadedFile::fake()->createWithContent(
            'exact-10mb.pdf',
            $pdfHeader.str_repeat('0', (10240 * 1024) - strlen($pdfHeader))
        );

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), ['proof' => $exact10MbPdf])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_payment_submission_and_proof_access_enforce_authorization_idor_and_bill_status(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $inactiveUser = User::factory()->member()->inactive()->create();
        $userWithoutProfile = User::factory()->member()->create(['is_active' => true]);

        $activeUserInactiveMember = User::factory()->member()->create(['is_active' => true]);
        $inactiveMember = Member::factory()->for($activeUserInactiveMember)->inactive('2026-04-01')->create();

        $memberUserA = User::factory()->member()->create();
        $memberA = Member::factory()->for($memberUserA)->create(['membership_status' => 'active']);

        $memberUserB = User::factory()->member()->create();
        $memberB = Member::factory()->for($memberUserB)->create(['membership_status' => 'active']);

        $publishedBill = Bill::factory()->for($admin, 'creator')->published()->create();
        $draftBill = Bill::factory()->for($admin, 'creator')->create(['status' => 'draft']);
        $cancelledBill = Bill::factory()->for($admin, 'creator')->cancelled()->create();

        $obligationA = BillMember::factory()->for($publishedBill)->for($memberA)->create();
        $draftObligationA = BillMember::factory()->for($draftBill)->for($memberA)->create();
        $cancelledObligationA = BillMember::factory()->for($cancelledBill)->for($memberA)->create();

        $obligationB = BillMember::factory()->for($publishedBill)->for($memberB)->create();
        $draftObligationB = BillMember::factory()->for($draftBill)->for($memberB)->create();
        $inactiveOwnObligation = BillMember::factory()->for($publishedBill)->for($inactiveMember)->create();

        $storedProofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationB->id,
            UploadedFile::fake()->image('b.jpg'),
            'existing-proof.jpg'
        );
        $paymentB = Payment::factory()->for($obligationB)->pending()->create([
            'proof_path' => $storedProofPath,
        ]);

        $cancelledProofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$cancelledObligationA->id,
            UploadedFile::fake()->image('c.jpg'),
            'cancelled-proof.jpg'
        );
        $cancelledPaymentA = Payment::factory()->for($cancelledObligationA)->pending()->create([
            'proof_path' => $cancelledProofPath,
        ]);

        $inactiveProofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$inactiveOwnObligation->id,
            UploadedFile::fake()->image('i.jpg'),
            'inactive-proof.jpg'
        );
        $inactivePayment = Payment::factory()->for($inactiveOwnObligation)->pending()->create([
            'proof_path' => $inactiveProofPath,
        ]);

        // Guest.
        $this->post(route('member.bills.payments.store', $obligationA), [])
            ->assertRedirect(route('login'));
        $this->get(route('member.payments.proof', $paymentB))
            ->assertRedirect(route('login'));

        // Admin.
        $this->actingAs($admin)
            ->post(route('member.bills.payments.store', $obligationA), [])
            ->assertForbidden();
        $this->actingAs($admin)
            ->get(route('member.payments.proof', $paymentB))
            ->assertForbidden();

        // Inactive user.
        $this->actingAs($inactiveUser)
            ->post(route('member.bills.payments.store', $obligationA), [])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactiveUser)
            ->get(route('member.payments.proof', $paymentB))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Missing Member profile.
        $this->actingAs($userWithoutProfile)
            ->post(route('member.bills.payments.store', $obligationA), [])
            ->assertForbidden();
        $this->actingAs($userWithoutProfile)
            ->get(route('member.payments.proof', $paymentB))
            ->assertForbidden();

        // Active user with inactive Member profile.
        $this->actingAs($activeUserInactiveMember)
            ->post(route('member.bills.payments.store', $inactiveOwnObligation), [
                'proof' => UploadedFile::fake()->image('blocked.jpg'),
            ])
            ->assertForbidden();
        $this->actingAs($activeUserInactiveMember)
            ->get(route('member.payments.proof', $inactivePayment))
            ->assertForbidden();

        // IDOR: Member A accessing Member B's obligations (even with empty payload or draft bill) and proof.
        $this->actingAs($memberUserA)
            ->post(route('member.bills.payments.store', $obligationB), [])
            ->assertForbidden();
        $this->actingAs($memberUserA)
            ->post(route('member.bills.payments.store', $draftObligationB), [])
            ->assertForbidden();
        $this->actingAs($memberUserA)
            ->get(route('member.payments.proof', $paymentB))
            ->assertForbidden();

        // Own draft and cancelled bills return 404 (even with empty payload) and do not write files.
        $this->actingAs($memberUserA)
            ->post(route('member.bills.payments.store', $draftObligationA), [])
            ->assertNotFound();
        $this->actingAs($memberUserA)
            ->post(route('member.bills.payments.store', $cancelledObligationA), [
                'proof' => UploadedFile::fake()->image('cancelled.jpg'),
            ])
            ->assertNotFound();
        $this->actingAs($memberUserA)
            ->get(route('member.payments.proof', $cancelledPaymentA))
            ->assertNotFound();

        // Nonexistent IDs return 404.
        $this->actingAs($memberUserA)
            ->post('/member/bills/999999/payments', [
                'proof' => UploadedFile::fake()->image('missing.jpg'),
            ])
            ->assertNotFound();
        $this->actingAs($memberUserA)
            ->get('/member/payments/999999/proof')
            ->assertNotFound();

        $this->assertDatabaseCount('payments', 3);
    }

    public function test_pending_paid_cancelled_obligations_and_verified_conflict_block_new_submission(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $billOne = Bill::factory()->for($admin, 'creator')->published()->create();
        $billTwo = Bill::factory()->for($admin, 'creator')->published()->create();
        $billThree = Bill::factory()->for($admin, 'creator')->published()->create();
        $billFour = Bill::factory()->for($admin, 'creator')->published()->create();

        $pendingObligation = BillMember::factory()->for($billOne)->for($member)->create(['status' => 'unpaid']);
        Payment::factory()->for($pendingObligation)->pending()->create();

        $paidObligation = BillMember::factory()->for($billTwo)->for($member)->paid()->create();
        $cancelledObligation = BillMember::factory()->for($billThree)->for($member)->cancelled()->create();

        $conflictObligation = BillMember::factory()->for($billFour)->for($member)->create(['status' => 'unpaid']);
        Payment::factory()->for($conflictObligation)->verified($admin)->create();

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $pendingObligation), [
                'proof' => UploadedFile::fake()->image('second.jpg'),
            ])
            ->assertRedirect(route('member.bills.show', $pendingObligation))
            ->assertSessionHas('error', 'Masih terdapat pengajuan pembayaran yang sedang menunggu verifikasi administrator.')
            ->assertSessionMissing('status');

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $paidObligation), [
                'proof' => UploadedFile::fake()->image('paid.jpg'),
            ])
            ->assertRedirect(route('member.bills.show', $paidObligation))
            ->assertSessionHas('error', 'Tagihan ini sudah berstatus lunas dan tidak memerlukan pengajuan bukti pembayaran baru.')
            ->assertSessionMissing('status');

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $cancelledObligation), [
                'proof' => UploadedFile::fake()->image('cancelled.jpg'),
            ])
            ->assertRedirect(route('member.bills.show', $cancelledObligation))
            ->assertSessionHas('error', 'Kewajiban tagihan ini tidak memenuhi syarat untuk pengajuan pembayaran.')
            ->assertSessionMissing('status');

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $conflictObligation), [
                'proof' => UploadedFile::fake()->image('conflict.jpg'),
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('payments', 2);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_rejected_payment_allows_resubmission_and_preserves_old_record_and_file(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 65000]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $oldPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$billMember->id,
            UploadedFile::fake()->image('old-blurry.jpg'),
            'old-rejected-proof.jpg'
        );

        $rejectedPayment = Payment::factory()
            ->for($billMember)
            ->rejected('Bukti transfer terpotong.', $admin)
            ->create([
                'amount' => 65000,
                'proof_path' => $oldPath,
            ]);

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), [
                'proof' => UploadedFile::fake()->image('new-clear.png', 400, 400),
            ])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHas('status', 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi administrator.');

        $this->assertSame('unpaid', $billMember->fresh()->status);
        $this->assertSame(2, $billMember->payments()->count());

        $rejectedPayment->refresh();
        $this->assertSame('rejected', $rejectedPayment->status);
        $this->assertSame('Bukti transfer terpotong.', $rejectedPayment->rejection_reason);
        $this->assertSame($oldPath, $rejectedPayment->proof_path);

        $newPayment = $billMember->payments()->where('status', 'pending')->firstOrFail();
        $this->assertNotSame($rejectedPayment->id, $newPayment->id);
        $this->assertNotSame($oldPath, $newPayment->proof_path);
        $this->assertSame('65000.00', $newPayment->amount);

        Storage::disk('local')->assertExists($oldPath);
        Storage::disk('local')->assertExists($newPayment->proof_path);
    }

    public function test_owner_can_access_private_proof_with_safe_headers_and_missing_or_invalid_file_returns_404(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $billJpg = Bill::factory()->for($admin, 'creator')->published()->create();
        $billPng = Bill::factory()->for($admin, 'creator')->published()->create();
        $billPdf = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMissing = Bill::factory()->for($admin, 'creator')->published()->create();

        $obligationJpg = BillMember::factory()->for($billJpg)->for($member)->create();
        $obligationPng = BillMember::factory()->for($billPng)->for($member)->create();
        $obligationPdf = BillMember::factory()->for($billPdf)->for($member)->create();
        $obligationMissing = BillMember::factory()->for($billMissing)->for($member)->create();

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $obligationJpg), [
                'proof' => UploadedFile::fake()->image('rahasia-foto.jpg', 200, 200),
            ])
            ->assertRedirect(route('member.bills.show', $obligationJpg));

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $obligationPng), [
                'proof' => UploadedFile::fake()->image('rahasia-struk.png', 200, 200),
            ])
            ->assertRedirect(route('member.bills.show', $obligationPng));

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $obligationPdf), [
                'proof' => UploadedFile::fake()->createWithContent(
                    'rahasia-dokumen.pdf',
                    "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"
                ),
            ])
            ->assertRedirect(route('member.bills.show', $obligationPdf));

        $jpgPayment = $obligationJpg->payments()->firstOrFail();
        $pngPayment = $obligationPng->payments()->firstOrFail();
        $pdfPayment = $obligationPdf->payments()->firstOrFail();

        $jpgResponse = $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $jpgPayment));
        $jpgResponse->assertOk();
        $jpgResponse->assertHeader('Content-Type', 'image/jpeg');
        $jpgResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $jpgResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$jpgPayment->id.'.jpg', (string) $jpgResponse->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('rahasia-foto', (string) $jpgResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', (string) $jpgResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $jpgResponse->headers->get('Cache-Control'));

        $pngResponse = $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $pngPayment));
        $pngResponse->assertOk();
        $pngResponse->assertHeader('Content-Type', 'image/png');
        $pngResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $pngResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$pngPayment->id.'.png', (string) $pngResponse->headers->get('Content-Disposition'));

        $pdfResponse = $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $pdfPayment));
        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
        $pdfResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $pdfResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$pdfPayment->id.'.pdf', (string) $pdfResponse->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('rahasia-dokumen', (string) $pdfResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $pdfResponse->headers->get('Cache-Control'));

        // Missing file returns 404.
        $missingFilePayment = Payment::factory()->for($obligationMissing)->pending()->create([
            'proof_path' => 'payment-proofs/bill-member-'.$obligationMissing->id.'/does-not-exist.jpg',
        ]);
        $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $missingFilePayment))
            ->assertNotFound();

        // Traversal path in DB returns 404.
        $traversalPayment = Payment::factory()->for($obligationMissing)->rejected('Invalid', $admin)->create([
            'proof_path' => '../secret.jpg',
        ]);
        $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $traversalPayment))
            ->assertNotFound();
    }

    public function test_database_failure_rolls_back_and_cleans_up_only_the_newly_uploaded_file(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $oldPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$billMember->id,
            UploadedFile::fake()->image('old.jpg'),
            'historical-rejected.jpg'
        );
        Payment::factory()->for($billMember)->rejected('Alasan lama.', $admin)->create([
            'proof_path' => $oldPath,
        ]);

        $originalDispatcher = Payment::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $creatingEvent = 'eloquent.creating: '.Payment::class;
        $originalCreatingListeners = $originalDispatcher->getRawListeners()[$creatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Payment::setEventDispatcher($isolatedDispatcher);

        Payment::creating(function (): void {
            throw new RuntimeException('Simulated payment insert failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($memberUser)
                ->post(route('member.bills.payments.store', $billMember), [
                    'proof' => UploadedFile::fake()->image('new-attempt.jpg'),
                ]);

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated payment insert failure.', $exception->getMessage());
        } finally {
            Payment::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Payment::getEventDispatcher());
        $this->assertSame(
            $originalCreatingListeners,
            $originalDispatcher->getRawListeners()[$creatingEvent] ?? []
        );

        $this->assertDatabaseCount('payments', 1);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
    }

    public function test_duplicate_pending_unique_constraint_violation_is_handled_gracefully_and_cleans_up_orphan_file(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 50000]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $originalDispatcher = Payment::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $creatingEvent = 'eloquent.creating: '.Payment::class;
        $originalCreatingListeners = $originalDispatcher->getRawListeners()[$creatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Payment::setEventDispatcher($isolatedDispatcher);

        // Simulate a competing pending insert arriving just before save() to trigger MySQL's real unique constraint.
        Payment::creating(function (Payment $payment): void {
            DB::table('payments')->insert([
                'bill_member_id' => $payment->bill_member_id,
                'amount' => $payment->amount,
                'proof_path' => 'payment-proofs/bill-member-'.$payment->bill_member_id.'/competing.jpg',
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $response = $this->actingAs($memberUser)
                ->post(route('member.bills.payments.store', $billMember), [
                    'proof' => UploadedFile::fake()->image('raced-upload.jpg'),
                ]);

            $response->assertRedirect(route('member.bills.show', $billMember));
            $response->assertSessionHas('error', 'Masih terdapat pengajuan pembayaran yang sedang menunggu verifikasi administrator.');
            $response->assertSessionMissing('status');
        } finally {
            Payment::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Payment::getEventDispatcher());
        $this->assertSame(
            $originalCreatingListeners,
            $originalDispatcher->getRawListeners()[$creatingEvent] ?? []
        );

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_member_bill_detail_ui_reflects_eligible_rejected_pending_and_paid_states(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);

        $eligibleBill = Bill::factory()->for($admin, 'creator')->published()->create();
        $rejectedBill = Bill::factory()->for($admin, 'creator')->published()->create();
        $pendingBill = Bill::factory()->for($admin, 'creator')->published()->create();
        $paidBill = Bill::factory()->for($admin, 'creator')->published()->create();

        $eligibleObligation = BillMember::factory()->for($eligibleBill)->for($member)->create(['status' => 'unpaid']);

        $rejectedObligation = BillMember::factory()->for($rejectedBill)->for($member)->create(['status' => 'unpaid']);
        $rejectedPayment = Payment::factory()->for($rejectedObligation)->rejected('Nominal kurang.', $admin)->create();

        $pendingObligation = BillMember::factory()->for($pendingBill)->for($member)->create(['status' => 'unpaid']);
        $pendingPayment = Payment::factory()->for($pendingObligation)->pending()->create();

        $paidObligation = BillMember::factory()->for($paidBill)->for($member)->paid()->create();
        $verifiedPayment = Payment::factory()->for($paidObligation)->verified($admin)->create();

        // Eligible obligation without prior payment.
        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $eligibleObligation))
            ->assertOk()
            ->assertSee('Kirim Bukti Pembayaran')
            ->assertSee(route('member.bills.payments.store', $eligibleObligation))
            ->assertSee('multipart/form-data', false)
            ->assertSee('type="file"', false)
            ->assertSee('accept=".jpg,.jpeg,.png,.pdf"', false)
            ->assertSee('10 MB');

        // Rejected obligation allows resubmission and shows rejection reason + proof link.
        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $rejectedObligation))
            ->assertOk()
            ->assertSee('Kirim Ulang Bukti Pembayaran')
            ->assertSee('Pengajuan sebelumnya ditolak oleh administrator.')
            ->assertSee('Nominal kurang.')
            ->assertSee('type="file"', false)
            ->assertSee(route('member.payments.proof', $rejectedPayment));

        // Pending obligation hides form, shows waiting notice, and preserves proof link.
        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $pendingObligation))
            ->assertOk()
            ->assertSee('Pengajuan Sedang Menunggu Verifikasi')
            ->assertDontSee('type="file"', false)
            ->assertDontSee('multipart/form-data', false)
            ->assertSee(route('member.payments.proof', $pendingPayment));

        // Paid obligation hides form and preserves proof link.
        $this->actingAs($memberUser)
            ->get(route('member.bills.show', $paidObligation))
            ->assertOk()
            ->assertDontSee('type="file"', false)
            ->assertDontSee('multipart/form-data', false)
            ->assertSee(route('member.payments.proof', $verifiedPayment));
    }

    public function test_valid_png_is_sanitized_reencoded_stored_privately_and_remains_decodable(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 55000]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $metadataMarker = 'UNTRUSTED_PNG_METADATA_PAYLOAD';
        $originalPngBytes = $this->buildValidPngWithTextChunk(120, 80, $metadataMarker);

        $this->assertStringContainsString($metadataMarker, $originalPngBytes);

        $uploadedPng = UploadedFile::fake()->createWithContent('bukti-dengan-metadata.png', $originalPngBytes);

        $this->actingAs($memberUser)
            ->post(route('member.bills.payments.store', $billMember), ['proof' => $uploadedPng])
            ->assertRedirect(route('member.bills.show', $billMember))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $payment = $billMember->payments()->firstOrFail();

        $this->assertMatchesRegularExpression(
            '/^payment-proofs\/bill-member-'.$billMember->id.'\/[0-9a-f-]{36}\.png$/',
            $payment->proof_path
        );
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $storedPngBytes = Storage::disk('local')->get($payment->proof_path);

        $this->assertIsString($storedPngBytes);
        $this->assertNotSame($originalPngBytes, $storedPngBytes);
        $this->assertStringNotContainsString($metadataMarker, $storedPngBytes);

        $redecoded = @imagecreatefromstring($storedPngBytes);
        $this->assertNotFalse($redecoded);
        $this->assertSame(120, imagesx($redecoded));
        $this->assertSame(80, imagesy($redecoded));
        imagedestroy($redecoded);

        $proofResponse = $this->actingAs($memberUser)
            ->get(route('member.payments.proof', $payment));
        $proofResponse->assertOk();
        $proofResponse->assertHeader('Content-Type', 'image/png');
        $proofResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $proofResponse->headers->get('Content-Disposition'));
    }

    public function test_png_exceeding_dimension_or_megapixel_limits_is_rejected_without_storing_file_or_record(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $oversizedCases = [
            'too-wide.png' => $this->buildPngWithHeaderDimensions(6001, 100),
            'too-tall.png' => $this->buildPngWithHeaderDimensions(100, 6001),
            'too-many-pixels.png' => $this->buildPngWithHeaderDimensions(4000, 3001),
        ];

        foreach ($oversizedCases as $filename => $pngBytes) {
            $file = UploadedFile::fake()->createWithContent($filename, $pngBytes);

            $this->actingAs($memberUser)
                ->from(route('member.bills.show', $billMember))
                ->post(route('member.bills.payments.store', $billMember), ['proof' => $file])
                ->assertRedirect(route('member.bills.show', $billMember))
                ->assertSessionHasErrors('proof');
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_malformed_or_truncated_png_is_rejected_without_storing_file_or_record(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $validPng = $this->buildValidPngWithTextChunk(100, 100, 'sample');
        $truncatedPng = substr($validPng, 0, (int) floor(strlen($validPng) / 2));
        $corruptIdatPng = $this->buildPngWithHeaderDimensions(100, 100, 'CORRUPTED_IDAT_BYTES');

        foreach (['truncated.png' => $truncatedPng, 'corrupt.png' => $corruptIdatPng] as $filename => $pngBytes) {
            $file = UploadedFile::fake()->createWithContent($filename, $pngBytes);

            $this->actingAs($memberUser)
                ->from(route('member.bills.show', $billMember))
                ->post(route('member.bills.payments.store', $billMember), ['proof' => $file])
                ->assertRedirect(route('member.bills.show', $billMember))
                ->assertSessionHasErrors('proof');
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function buildValidPngWithTextChunk(int $width, int $height, string $comment): string
    {
        $image = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($image, 30, 64, 175);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $bg);

        ob_start();
        imagepng($image);
        $rawPng = (string) ob_get_clean();
        imagedestroy($image);

        $textData = "Comment\0".$comment;
        $textChunk = pack('N', strlen($textData)).'tEXt'.$textData.pack('N', crc32('tEXt'.$textData));

        // Insert tEXt chunk immediately before the final 12-byte IEND chunk.
        return substr($rawPng, 0, -12).$textChunk.substr($rawPng, -12);
    }

    private function buildPngWithHeaderDimensions(int $width, int $height, ?string $corruptIdatPayload = null): string
    {
        $signature = "\x89PNG\r\n\x1a\n";
        $ihdrData = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $ihdrChunk = pack('N', strlen($ihdrData)).'IHDR'.$ihdrData.pack('N', crc32('IHDR'.$ihdrData));
        $idatChunk = '';

        if ($corruptIdatPayload !== null) {
            $idatChunk = pack('N', strlen($corruptIdatPayload)).'IDAT'.$corruptIdatPayload.pack('N', crc32('IDAT'.$corruptIdatPayload));
        }

        $iendChunk = pack('N', 0).'IEND'.pack('N', crc32('IEND'));

        return $signature.$ihdrChunk.$idatChunk.$iendChunk;
    }
}
