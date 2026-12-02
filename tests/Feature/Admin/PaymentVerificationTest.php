<?php

namespace Tests\Feature\Admin;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_member_and_inactive_admin_cannot_access_admin_payment_routes_and_invalid_methods_or_ids_are_rejected(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $proofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$billMember->id,
            UploadedFile::fake()->image('proof.jpg'),
            'proof.jpg'
        );
        $payment = Payment::factory()->for($billMember)->pending()->create(['proof_path' => $proofPath]);

        // Guest.
        $this->get(route('admin.payments.index'))->assertRedirect(route('login'));
        $this->get(route('admin.payments.show', $payment))->assertRedirect(route('login'));
        $this->get(route('admin.payments.proof', $payment))->assertRedirect(route('login'));
        $this->patch(route('admin.payments.verify', $payment))->assertRedirect(route('login'));
        $this->patch(route('admin.payments.reject', $payment), ['rejection_reason' => 'Alasan valid'])->assertRedirect(route('login'));

        // Active member.
        $this->actingAs($memberUser)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($memberUser)->get(route('admin.payments.show', $payment))->assertForbidden();
        $this->actingAs($memberUser)->get(route('admin.payments.proof', $payment))->assertForbidden();
        $this->actingAs($memberUser)->patch(route('admin.payments.verify', $payment))->assertForbidden();
        $this->actingAs($memberUser)->patch(route('admin.payments.reject', $payment), ['rejection_reason' => 'Alasan valid'])->assertForbidden();

        // Inactive admin.
        $this->actingAs($inactiveAdmin)
            ->get(route('admin.payments.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactiveAdmin)
            ->patch(route('admin.payments.verify', $payment))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactiveAdmin)
            ->patch(route('admin.payments.reject', $payment), ['rejection_reason' => 'Alasan valid'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Active admin with nonexistent payment IDs.
        $this->actingAs($admin)->get('/admin/payments/999999')->assertNotFound();
        $this->actingAs($admin)->get('/admin/payments/999999/proof')->assertNotFound();
        $this->actingAs($admin)->patch('/admin/payments/999999/verify')->assertNotFound();
        $this->actingAs($admin)->patch('/admin/payments/999999/reject', ['rejection_reason' => 'Alasan valid'])->assertNotFound();

        // Disallowed HTTP methods.
        $this->actingAs($admin)->get(route('admin.payments.verify', $payment))->assertStatus(405);
        $this->actingAs($admin)->get(route('admin.payments.reject', $payment))->assertStatus(405);
        $this->actingAs($admin)->delete(route('admin.payments.show', $payment))->assertStatus(405);

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertSame('unpaid', $billMember->fresh()->status);
    }

    public function test_admin_payment_index_defaults_to_pending_and_supports_status_filters_and_invalid_query_fallback(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        $reviewer = User::factory()->admin()->create(['name' => 'Bendahara Review']);

        $memberUserPending = User::factory()->member()->create([
            'name' => 'Anggota Pending',
            'password' => 'secret-pending-pass',
            'remember_token' => 'SECRET_PENDING_TOKEN',
        ]);
        $memberPending = Member::factory()->for($memberUserPending)->create(['member_number' => 'MBR-PND-01']);

        $memberUserVerified = User::factory()->member()->create(['name' => 'Anggota Verified']);
        $memberVerified = Member::factory()->for($memberUserVerified)->create(['member_number' => 'MBR-VER-01']);

        $memberUserRejected = User::factory()->member()->create(['name' => 'Anggota Rejected']);
        $memberRejected = Member::factory()->for($memberUserRejected)->create(['member_number' => 'MBR-REJ-01']);

        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Bulanan Juli',
            'amount' => 50000,
        ]);

        $pendingObligation = BillMember::factory()->for($bill)->for($memberPending)->create(['status' => 'unpaid']);
        $verifiedObligation = BillMember::factory()->for($bill)->for($memberVerified)->paid()->create();
        $rejectedObligation = BillMember::factory()->for($bill)->for($memberRejected)->create(['status' => 'unpaid']);

        Payment::factory()->for($pendingObligation)->pending()->create([
            'amount' => 50000,
            'proof_path' => 'payment-proofs/secret-path-pending.jpg',
        ]);
        Payment::factory()->for($verifiedObligation)->verified($reviewer)->create([
            'amount' => 50000,
            'proof_path' => 'payment-proofs/secret-path-verified.jpg',
        ]);
        Payment::factory()->for($rejectedObligation)->rejected('Nominal kurang.', $reviewer)->create([
            'amount' => 50000,
            'proof_path' => 'payment-proofs/secret-path-rejected.jpg',
        ]);

        // Dashboard and navigation link to admin.payments.index.
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Verifikasi Pembayaran')
            ->assertSee(route('admin.payments.index'));

        // Default filter is pending.
        $defaultResponse = $this->actingAs($admin)
            ->get(route('admin.payments.index'));
        $defaultResponse->assertOk();
        $defaultResponse->assertViewIs('admin.payments.index');
        $defaultResponse->assertSee('Anggota Pending');
        $defaultResponse->assertSee('MBR-PND-01');
        $defaultResponse->assertSee('Rp 50.000');
        $defaultResponse->assertDontSee('Anggota Verified');
        $defaultResponse->assertDontSee('Anggota Rejected');
        $defaultResponse->assertDontSee('secret-pending-pass');
        $defaultResponse->assertDontSee($memberUserPending->password);
        $defaultResponse->assertDontSee('SECRET_PENDING_TOKEN');
        $defaultResponse->assertDontSee('secret-path-pending.jpg');

        // Filter verified.
        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'verified']))
            ->assertOk()
            ->assertSee('Anggota Verified')
            ->assertSee('Bendahara Review')
            ->assertDontSee('Anggota Pending')
            ->assertDontSee('Anggota Rejected');

        // Filter rejected.
        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Anggota Rejected')
            ->assertSee('Bendahara Review')
            ->assertDontSee('Anggota Pending')
            ->assertDontSee('Anggota Verified');

        // Filter all.
        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Anggota Pending')
            ->assertSee('Anggota Verified')
            ->assertSee('Anggota Rejected');

        // Invalid or non-string status falls back safely to pending.
        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'invalid-value']))
            ->assertOk()
            ->assertSee('Anggota Pending')
            ->assertDontSee('Anggota Verified')
            ->assertDontSee('Anggota Rejected');

        $this->actingAs($admin)
            ->get('/admin/payments?status[]=verified&search[]=test')
            ->assertOk()
            ->assertSee('Anggota Pending')
            ->assertDontSee('Anggota Verified');
    }

    public function test_admin_payment_index_searches_member_name_number_bill_title_and_treats_wildcards_literally(): void
    {
        $admin = User::factory()->admin()->create();

        $userAlpha = User::factory()->member()->create(['name' => 'Rina Permata']);
        $memberAlpha = Member::factory()->for($userAlpha)->create(['member_number' => 'MBR-ALPHA-01']);

        $userBeta = User::factory()->member()->create(['name' => 'Budi Santoso']);
        $memberBeta = Member::factory()->for($userBeta)->create(['member_number' => 'MBR-BETA-02']);

        $wildcardBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran 100% Kas_Khusus',
        ]);
        $otherBill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran 1000 KasXKhusus',
        ]);

        $obligationAlpha = BillMember::factory()->for($wildcardBill)->for($memberAlpha)->create();
        $obligationBeta = BillMember::factory()->for($otherBill)->for($memberBeta)->create();

        Payment::factory()->for($obligationAlpha)->pending()->create();
        Payment::factory()->for($obligationBeta)->pending()->create();

        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['search' => 'Rina Permata']))
            ->assertOk()
            ->assertSee('Rina Permata')
            ->assertDontSee('Budi Santoso');

        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['search' => 'MBR-BETA-02']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Rina Permata');

        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['search' => '100% Kas_Khusus']))
            ->assertOk()
            ->assertSee('Iuran 100% Kas_Khusus')
            ->assertDontSee('Iuran 1000 KasXKhusus');
    }

    public function test_admin_payment_index_paginates_preserving_query_parameters_and_shows_empty_state(): void
    {
        $admin = User::factory()->admin()->create();

        // Empty state.
        $this->actingAs($admin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Tidak ada pengajuan pembayaran yang ditemukan.');

        for ($i = 1; $i <= 12; $i++) {
            $memberUser = User::factory()->member()->create(['name' => sprintf('Anggota Antre %02d', $i)]);
            $member = Member::factory()->for($memberUser)->create();
            $bill = Bill::factory()->for($admin, 'creator')->published()->create([
                'title' => sprintf('Tagihan Antre %02d', $i),
            ]);
            $obligation = BillMember::factory()->for($bill)->for($member)->create();
            Payment::factory()->for($obligation)->pending()->create([
                'created_at' => Carbon::create(2026, 6, $i, 10, 0, 0),
                'updated_at' => Carbon::create(2026, 6, $i, 10, 0, 0),
            ]);
        }

        $pageOne = $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'all', 'search' => 'Antre']));
        $pageOne->assertOk();
        $pageOne->assertSee('Anggota Antre 12');
        $pageOne->assertDontSee('Anggota Antre 01');
        $pageOne->assertSee('status=all');
        $pageOne->assertSee('search=Antre');

        $pageTwo = $this->actingAs($admin)
            ->get(route('admin.payments.index', ['status' => 'all', 'search' => 'Antre', 'page' => 2]));
        $pageTwo->assertOk();
        $pageTwo->assertSee('Anggota Antre 01');
        $pageTwo->assertSee('Anggota Antre 02');
        $pageTwo->assertDontSee('Anggota Antre 12');
    }

    public function test_admin_payment_show_and_private_proof_access_handle_images_pdf_missing_files_and_history(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create(['name' => 'Admin Pemeriksa']);
        $memberUser = User::factory()->member()->create(['name' => 'Sari Anggota']);
        $member = Member::factory()->for($memberUser)->create([
            'member_number' => 'MBR-DET-01',
            'membership_status' => 'active',
        ]);

        $billJpg = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Bukti Gambar',
            'amount' => 60000,
        ]);
        $billPng = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Iuran Bukti PNG']);
        $billPdf = Bill::factory()->for($admin, 'creator')->published()->create(['title' => 'Iuran Bukti PDF']);

        $obligationJpg = BillMember::factory()->for($billJpg)->for($member)->create(['status' => 'unpaid']);
        $obligationPng = BillMember::factory()->for($billPng)->for($member)->create(['status' => 'unpaid']);
        $obligationPdf = BillMember::factory()->for($billPdf)->for($member)->create(['status' => 'unpaid']);

        $oldRejectedPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationJpg->id,
            UploadedFile::fake()->image('old-blur.jpg'),
            'old-rejected-secret.jpg'
        );
        $rejectedHistory = Payment::factory()->for($obligationJpg)->rejected('Gambar sebelumnya buram.', $admin)->create([
            'amount' => 60000,
            'proof_path' => $oldRejectedPath,
            'created_at' => Carbon::create(2026, 6, 1, 9, 0, 0),
        ]);

        $jpgPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationJpg->id,
            UploadedFile::fake()->image('new-clear.jpg'),
            'current-jpg-secret.jpg'
        );
        $jpgPayment = Payment::factory()->for($obligationJpg)->pending()->create([
            'amount' => 60000,
            'proof_path' => $jpgPath,
            'created_at' => Carbon::create(2026, 6, 2, 10, 0, 0),
        ]);

        $pngPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationPng->id,
            UploadedFile::fake()->image('bukti.png'),
            'current-png.png'
        );
        $pngPayment = Payment::factory()->for($obligationPng)->pending()->create(['proof_path' => $pngPath]);

        $pdfPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationPdf->id,
            UploadedFile::fake()->createWithContent('dokumen.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"),
            'current-pdf-secret.pdf'
        );
        $pdfPayment = Payment::factory()->for($obligationPdf)->pending()->create(['proof_path' => $pdfPath]);

        // Show page for JPG pending payment.
        $jpgShow = $this->actingAs($admin)->get(route('admin.payments.show', $jpgPayment));
        $jpgShow->assertOk();
        $jpgShow->assertViewIs('admin.payments.show');
        $jpgShow->assertSee('Iuran Bukti Gambar');
        $jpgShow->assertSee('Rp 60.000');
        $jpgShow->assertSee('Sari Anggota');
        $jpgShow->assertSee('MBR-DET-01');
        $jpgShow->assertSee(route('admin.bills.show', $billJpg));
        $jpgShow->assertSee(route('admin.members.show', $member));
        $jpgShow->assertSee('<img', false);
        $jpgShow->assertSee(route('admin.payments.proof', $jpgPayment));
        $jpgShow->assertSee('Buka di Tab Baru');
        $jpgShow->assertSee('Verifikasi Pembayaran');
        $jpgShow->assertSee('Tolak Pembayaran');
        $jpgShow->assertSee('Gambar sebelumnya buram.');
        $jpgShow->assertSee(route('admin.payments.show', $rejectedHistory));
        $jpgShow->assertDontSee('current-jpg-secret.jpg');
        $jpgShow->assertDontSee('old-rejected-secret.jpg');
        $jpgShow->assertDontSee('<iframe', false);
        $jpgShow->assertDontSee('<embed', false);

        // Show page for rejected payment hides action forms.
        $this->actingAs($admin)
            ->get(route('admin.payments.show', $rejectedHistory))
            ->assertOk()
            ->assertSee('Gambar sebelumnya buram.')
            ->assertDontSee(route('admin.payments.verify', $rejectedHistory))
            ->assertDontSee(route('admin.payments.reject', $rejectedHistory));

        // Show page for PDF payment provides download link only (no iframe/embed/img).
        $pdfShow = $this->actingAs($admin)->get(route('admin.payments.show', $pdfPayment));
        $pdfShow->assertOk();
        $pdfShow->assertSee('Unduh Bukti Pembayaran');
        $pdfShow->assertSee(route('admin.payments.proof', $pdfPayment));
        $pdfShow->assertDontSee('<img', false);
        $pdfShow->assertDontSee('<iframe', false);
        $pdfShow->assertDontSee('<embed', false);
        $pdfShow->assertDontSee('current-pdf-secret.pdf');

        // Private proof endpoint headers for JPG, PNG, PDF.
        $jpgProofResponse = $this->actingAs($admin)->get(route('admin.payments.proof', $jpgPayment));
        $jpgProofResponse->assertOk();
        $jpgProofResponse->assertHeader('Content-Type', 'image/jpeg');
        $jpgProofResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $jpgProofResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$jpgPayment->id.'.jpg', (string) $jpgProofResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', (string) $jpgProofResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $jpgProofResponse->headers->get('Cache-Control'));

        $pngProofResponse = $this->actingAs($admin)->get(route('admin.payments.proof', $pngPayment));
        $pngProofResponse->assertOk();
        $pngProofResponse->assertHeader('Content-Type', 'image/png');
        $pngProofResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $pngProofResponse->headers->get('Content-Disposition'));

        $pdfProofResponse = $this->actingAs($admin)->get(route('admin.payments.proof', $pdfPayment));
        $pdfProofResponse->assertOk();
        $pdfProofResponse->assertHeader('Content-Type', 'application/pdf');
        $pdfProofResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $pdfProofResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$pdfPayment->id.'.pdf', (string) $pdfProofResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $pdfProofResponse->headers->get('Cache-Control'));

        // Missing file and path traversal return 404.
        $missingFilePayment = Payment::factory()->for($obligationJpg)->rejected('Hilang', $admin)->create([
            'proof_path' => 'payment-proofs/bill-member-'.$obligationJpg->id.'/missing.jpg',
        ]);
        $traversalPayment = Payment::factory()->for($obligationJpg)->rejected('Traversal', $admin)->create([
            'proof_path' => '../secret.jpg',
        ]);

        $this->actingAs($admin)->get(route('admin.payments.proof', $missingFilePayment))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.payments.proof', $traversalPayment))->assertNotFound();
    }

    public function test_admin_can_verify_pending_payment_ignoring_tampered_payload_and_updating_member_view(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create(['name' => 'Admin Verifikator']);
        $otherAdmin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create([
            'title' => 'Iuran Verifikasi Juli',
            'amount' => 75000,
        ]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $proofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$billMember->id,
            UploadedFile::fake()->image('bukti.jpg'),
            'valid-proof.jpg'
        );
        $payment = Payment::factory()->for($billMember)->pending()->create([
            'amount' => 75000,
            'proof_path' => $proofPath,
        ]);

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 1, 11, 30, 0));

            $response = $this->actingAs($admin)->patch(route('admin.payments.verify', $payment), [
                'amount' => 1,
                'status' => 'rejected',
                'reviewed_by' => $otherAdmin->id,
                'reviewed_at' => '2020-01-01 00:00:00',
                'rejection_reason' => 'Manipulasi alasan',
                'proof_path' => '../evil.jpg',
            ]);

            $response->assertRedirect(route('admin.payments.show', $payment));
            $response->assertSessionHas('status', 'Pembayaran berhasil diverifikasi dan kewajiban anggota ditandai lunas.');
            $response->assertSessionMissing('error');

            $payment->refresh();
            $billMember->refresh();

            $this->assertSame('verified', $payment->status);
            $this->assertSame($admin->id, $payment->reviewed_by);
            $this->assertSame('2026-07-01 11:30:00', $payment->reviewed_at?->toDateTimeString());
            $this->assertNull($payment->rejection_reason);
            $this->assertSame('75000.00', $payment->amount);
            $this->assertSame($proofPath, $payment->proof_path);
            $this->assertSame('paid', $billMember->status);
            Storage::disk('local')->assertExists($proofPath);

            // Member view now shows paid & verified without upload form.
            $this->actingAs($memberUser)
                ->get(route('member.bills.show', $billMember))
                ->assertOk()
                ->assertSee('Lunas')
                ->assertSee('Terverifikasi')
                ->assertSee('01 Jul 2026 11:30')
                ->assertDontSee('type="file"', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_can_reject_pending_payment_and_member_can_see_reason_and_resubmit(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create(['membership_status' => 'active']);
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 90000]);
        $billMember = BillMember::factory()->for($bill)->for($member)->create(['status' => 'unpaid']);

        $proofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$billMember->id,
            UploadedFile::fake()->image('blurry.jpg'),
            'first-attempt.jpg'
        );
        $payment = Payment::factory()->for($billMember)->pending()->create([
            'amount' => 90000,
            'proof_path' => $proofPath,
        ]);

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 2, 14, 15, 0));

            $response = $this->actingAs($admin)->patch(route('admin.payments.reject', $payment), [
                'rejection_reason' => '   Nominal transfer pada bukti tidak terbaca dengan jelas.   ',
                'amount' => 1,
                'status' => 'verified',
                'reviewed_by' => $otherAdmin->id,
                'reviewed_at' => '2020-01-01 00:00:00',
                'proof_path' => '../evil.jpg',
            ]);

            $response->assertRedirect(route('admin.payments.show', $payment));
            $response->assertSessionHas('status', 'Pengajuan pembayaran ditolak. Anggota dapat mengirim ulang bukti pembayaran baru.');
            $response->assertSessionMissing('error');

            $payment->refresh();
            $billMember->refresh();

            $this->assertSame('rejected', $payment->status);
            $this->assertSame('Nominal transfer pada bukti tidak terbaca dengan jelas.', $payment->rejection_reason);
            $this->assertSame($admin->id, $payment->reviewed_by);
            $this->assertSame('2026-07-02 14:15:00', $payment->reviewed_at?->toDateTimeString());
            $this->assertSame('90000.00', $payment->amount);
            $this->assertSame($proofPath, $payment->proof_path);
            $this->assertSame('unpaid', $billMember->status);
            Storage::disk('local')->assertExists($proofPath);

            // Member sees rejection reason and can resubmit a new proof.
            $this->actingAs($memberUser)
                ->get(route('member.bills.show', $billMember))
                ->assertOk()
                ->assertSee('Nominal transfer pada bukti tidak terbaca dengan jelas.')
                ->assertSee('Kirim Ulang Bukti Pembayaran')
                ->assertSee('type="file"', false);

            $this->actingAs($memberUser)
                ->post(route('member.bills.payments.store', $billMember), [
                    'proof' => UploadedFile::fake()->image('resubmitted-clear.jpg'),
                ])
                ->assertRedirect(route('member.bills.show', $billMember))
                ->assertSessionHas('status');

            $this->assertSame(2, $billMember->payments()->count());
            Storage::disk('local')->assertExists($proofPath);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_reject_payment_validates_rejection_reason_strictly(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->create(['status' => 'unpaid']);
        $payment = Payment::factory()->for($billMember)->pending()->create();

        $invalidReasons = [
            '',
            '     ',
            'Foto',
            '  abcd  ',
            ['array-reason'],
            str_repeat('a', 1001),
        ];

        foreach ($invalidReasons as $invalidReason) {
            $this->actingAs($admin)
                ->from(route('admin.payments.show', $payment))
                ->patch(route('admin.payments.reject', $payment), [
                    'rejection_reason' => $invalidReason,
                ])
                ->assertRedirect(route('admin.payments.show', $payment))
                ->assertSessionHasErrors('rejection_reason');
        }

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertNull($payment->rejection_reason);

        // Exact 5 characters after trim is accepted.
        $this->actingAs($admin)
            ->patch(route('admin.payments.reject', $payment), [
                'rejection_reason' => '  Buram  ',
            ])
            ->assertRedirect(route('admin.payments.show', $payment))
            ->assertSessionHas('status');

        $this->assertSame('Buram', $payment->fresh()->rejection_reason);

        // Exact 1000 characters is accepted.
        $secondBillMember = BillMember::factory()->for($bill)->create(['status' => 'unpaid']);
        $secondPayment = Payment::factory()->for($secondBillMember)->pending()->create();
        $maxReason = str_repeat('x', 1000);

        $this->actingAs($admin)
            ->patch(route('admin.payments.reject', $secondPayment), [
                'rejection_reason' => $maxReason,
            ])
            ->assertRedirect(route('admin.payments.show', $secondPayment))
            ->assertSessionHas('status');

        $this->assertSame($maxReason, $secondPayment->fresh()->rejection_reason);
    }

    public function test_admin_can_review_and_access_proof_for_historical_submissions_of_inactive_members(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $inactiveMemberUser = User::factory()->member()->inactive()->create(['name' => 'Eks Anggota']);
        $inactiveMember = Member::factory()
            ->for($inactiveMemberUser)
            ->inactive('2026-05-01')
            ->create(['member_number' => 'MBR-EX-01']);

        $billOne = Bill::factory()->for($admin, 'creator')->published()->create();
        $billTwo = Bill::factory()->for($admin, 'creator')->published()->create();

        $obligationToVerify = BillMember::factory()->for($billOne)->for($inactiveMember)->create(['status' => 'unpaid']);
        $obligationToReject = BillMember::factory()->for($billTwo)->for($inactiveMember)->create(['status' => 'unpaid']);

        $proofPath = Storage::disk('local')->putFileAs(
            'payment-proofs/bill-member-'.$obligationToVerify->id,
            UploadedFile::fake()->image('historical.jpg'),
            'historical.jpg'
        );

        $verifyPayment = Payment::factory()->for($obligationToVerify)->pending()->create(['proof_path' => $proofPath]);
        $rejectPayment = Payment::factory()->for($obligationToReject)->pending()->create(['proof_path' => $proofPath]);

        $this->actingAs($admin)
            ->get(route('admin.payments.show', $verifyPayment))
            ->assertOk()
            ->assertSee('Eks Anggota')
            ->assertSee('Tidak Aktif')
            ->assertSee('Verifikasi Pembayaran');

        $this->actingAs($admin)
            ->get(route('admin.payments.proof', $verifyPayment))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($admin)
            ->patch(route('admin.payments.verify', $verifyPayment))
            ->assertRedirect(route('admin.payments.show', $verifyPayment))
            ->assertSessionHas('status');

        $this->assertSame('verified', $verifyPayment->fresh()->status);
        $this->assertSame('paid', $obligationToVerify->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.payments.reject', $rejectPayment), [
                'rejection_reason' => 'Bukti historis tidak sesuai mutasi.',
            ])
            ->assertRedirect(route('admin.payments.show', $rejectPayment))
            ->assertSessionHas('status');

        $this->assertSame('rejected', $rejectPayment->fresh()->status);
        $this->assertSame('unpaid', $obligationToReject->fresh()->status);
    }

    public function test_already_processed_payments_non_published_bills_and_verified_conflicts_are_blocked(): void
    {
        $firstAdmin = User::factory()->admin()->create();
        $secondAdmin = User::factory()->admin()->create();

        $publishedBill = Bill::factory()->for($firstAdmin, 'creator')->published()->create();
        $draftBill = Bill::factory()->for($firstAdmin, 'creator')->create(['status' => 'draft']);
        $cancelledBill = Bill::factory()->for($firstAdmin, 'creator')->cancelled()->create();

        $verifiedReviewedAt = Carbon::create(2026, 6, 1, 9, 0, 0);
        $verifiedObligation = BillMember::factory()->for($publishedBill)->paid()->create();
        $verifiedPayment = Payment::factory()->for($verifiedObligation)->verified($firstAdmin, $verifiedReviewedAt)->create();

        $rejectedReviewedAt = Carbon::create(2026, 6, 2, 10, 0, 0);
        $rejectedObligation = BillMember::factory()->for($publishedBill)->create(['status' => 'unpaid']);
        $rejectedPayment = Payment::factory()
            ->for($rejectedObligation)
            ->rejected('Alasan awal tetap.', $firstAdmin, $rejectedReviewedAt)
            ->create();

        $draftObligation = BillMember::factory()->for($draftBill)->create(['status' => 'unpaid']);
        $draftPayment = Payment::factory()->for($draftObligation)->pending()->create();

        $cancelledObligation = BillMember::factory()->for($cancelledBill)->create(['status' => 'unpaid']);
        $cancelledPayment = Payment::factory()->for($cancelledObligation)->pending()->create();

        $conflictObligation = BillMember::factory()->for($publishedBill)->create(['status' => 'unpaid']);
        Payment::factory()->for($conflictObligation)->verified($firstAdmin)->create();
        $conflictPendingPayment = Payment::factory()->for($conflictObligation)->pending()->create();

        // Already verified payment cannot be verified or rejected again.
        $this->actingAs($secondAdmin)
            ->patch(route('admin.payments.verify', $verifiedPayment))
            ->assertRedirect(route('admin.payments.show', $verifiedPayment))
            ->assertSessionHas('error', 'Pengajuan pembayaran ini sudah diverifikasi sebelumnya.');

        $this->actingAs($secondAdmin)
            ->patch(route('admin.payments.reject', $verifiedPayment), [
                'rejection_reason' => 'Coba tolak yang sudah lunas.',
            ])
            ->assertRedirect(route('admin.payments.show', $verifiedPayment))
            ->assertSessionHas('error', 'Pengajuan pembayaran ini sudah diverifikasi dan tidak dapat ditolak.');

        $verifiedPayment->refresh();
        $this->assertSame('verified', $verifiedPayment->status);
        $this->assertSame($firstAdmin->id, $verifiedPayment->reviewed_by);
        $this->assertSame('2026-06-01 09:00:00', $verifiedPayment->reviewed_at?->toDateTimeString());
        $this->assertNull($verifiedPayment->rejection_reason);

        // Already rejected payment cannot be verified or rejected again.
        $this->actingAs($secondAdmin)
            ->patch(route('admin.payments.verify', $rejectedPayment))
            ->assertRedirect(route('admin.payments.show', $rejectedPayment))
            ->assertSessionHas('error', 'Pengajuan pembayaran ini sudah ditolak sebelumnya dan tidak dapat diverifikasi.');

        $this->actingAs($secondAdmin)
            ->patch(route('admin.payments.reject', $rejectedPayment), [
                'rejection_reason' => 'Coba timpa alasan penolakan.',
            ])
            ->assertRedirect(route('admin.payments.show', $rejectedPayment))
            ->assertSessionHas('error', 'Pengajuan pembayaran ini sudah ditolak sebelumnya.');

        $rejectedPayment->refresh();
        $this->assertSame('rejected', $rejectedPayment->status);
        $this->assertSame($firstAdmin->id, $rejectedPayment->reviewed_by);
        $this->assertSame('2026-06-02 10:00:00', $rejectedPayment->reviewed_at?->toDateTimeString());
        $this->assertSame('Alasan awal tetap.', $rejectedPayment->rejection_reason);

        // Non-published bills cannot be verified.
        $this->actingAs($firstAdmin)
            ->patch(route('admin.payments.verify', $draftPayment))
            ->assertRedirect(route('admin.payments.show', $draftPayment))
            ->assertSessionHas('error', 'Pembayaran untuk tagihan yang tidak dipublikasikan tidak dapat diverifikasi.');
        $this->assertSame('pending', $draftPayment->fresh()->status);

        $this->actingAs($firstAdmin)
            ->patch(route('admin.payments.verify', $cancelledPayment))
            ->assertRedirect(route('admin.payments.show', $cancelledPayment))
            ->assertSessionHas('error', 'Pembayaran untuk tagihan yang tidak dipublikasikan tidak dapat diverifikasi.');
        $this->assertSame('pending', $cancelledPayment->fresh()->status);

        // Existing verified payment conflict returns 409.
        $this->actingAs($secondAdmin)
            ->patch(route('admin.payments.verify', $conflictPendingPayment))
            ->assertStatus(409);
        $this->assertSame('pending', $conflictPendingPayment->fresh()->status);
    }

    public function test_verify_rolls_back_atomically_when_bill_member_update_fails(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create();
        $billMember = BillMember::factory()->for($bill)->create(['status' => 'unpaid']);
        $payment = Payment::factory()->for($billMember)->pending()->create();

        $originalDispatcher = BillMember::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $updatingEvent = 'eloquent.updating: '.BillMember::class;
        $originalUpdatingListeners = $originalDispatcher->getRawListeners()[$updatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        BillMember::setEventDispatcher($isolatedDispatcher);

        BillMember::updating(function (): void {
            throw new RuntimeException('Simulated bill member update failure.');
        });

        try {
            $this->withoutExceptionHandling();

            $this->actingAs($admin)
                ->patch(route('admin.payments.verify', $payment));

            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated bill member update failure.', $exception->getMessage());
        } finally {
            BillMember::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, BillMember::getEventDispatcher());
        $this->assertSame(
            $originalUpdatingListeners,
            $originalDispatcher->getRawListeners()[$updatingEvent] ?? []
        );

        $payment->refresh();
        $billMember->refresh();

        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertNull($payment->reviewed_at);
        $this->assertSame('unpaid', $billMember->status);
    }

    public function test_verify_handles_duplicate_verified_unique_constraint_violation_atomically(): void
    {
        $admin = User::factory()->admin()->create();
        $bill = Bill::factory()->for($admin, 'creator')->published()->create(['amount' => 50000]);
        $billMember = BillMember::factory()->for($bill)->create(['status' => 'unpaid']);
        $payment = Payment::factory()->for($billMember)->pending()->create(['amount' => 50000]);

        $originalDispatcher = Payment::getEventDispatcher();
        $this->assertInstanceOf(Dispatcher::class, $originalDispatcher);

        $updatingEvent = 'eloquent.updating: '.Payment::class;
        $originalUpdatingListeners = $originalDispatcher->getRawListeners()[$updatingEvent] ?? [];

        $isolatedDispatcher = clone $originalDispatcher;
        Payment::setEventDispatcher($isolatedDispatcher);

        // Simulate a competing verified payment row arriving just before update to trigger MySQL's real unique constraint.
        Payment::updating(function (Payment $updatingPayment) use ($admin): void {
            DB::table('payments')->insert([
                'bill_member_id' => $updatingPayment->bill_member_id,
                'amount' => $updatingPayment->amount,
                'proof_path' => 'payment-proofs/bill-member-'.$updatingPayment->bill_member_id.'/competing-verified.jpg',
                'status' => 'verified',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $response = $this->actingAs($admin)
                ->patch(route('admin.payments.verify', $payment));

            $response->assertRedirect(route('admin.payments.show', $payment));
            $response->assertSessionHas('error', 'Kewajiban tagihan ini sudah memiliki pembayaran terverifikasi.');
            $response->assertSessionMissing('status');
        } finally {
            Payment::setEventDispatcher($originalDispatcher);
        }

        $this->assertSame($originalDispatcher, Payment::getEventDispatcher());
        $this->assertSame(
            $originalUpdatingListeners,
            $originalDispatcher->getRawListeners()[$updatingEvent] ?? []
        );

        $payment->refresh();
        $billMember->refresh();

        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertNull($payment->reviewed_at);
        $this->assertSame('unpaid', $billMember->status);
        $this->assertDatabaseCount('payments', 1);
    }
}
