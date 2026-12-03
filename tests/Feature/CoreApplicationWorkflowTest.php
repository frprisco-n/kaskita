<?php

namespace Tests\Feature;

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

class CoreApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_complete_dues_lifecycle_stays_consistent_across_admin_and_member_modules(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        try {
            Carbon::setTestNow(Carbon::create(2026, 7, 10, 9, 0, 0));

            $admin = User::factory()->admin()->create([
                'email' => 'admin-workflow@kaskita.test',
                'password' => 'admin-secret-pass',
            ]);

            // 1. Admin logs in via form and creates two active members through member management.
            $this->switchActorViaLogin($admin->email, 'admin-secret-pass', $admin);

            $memberA = $this->createMemberViaAdminEndpoint([
                'name' => 'Anggota Alur Alpha',
                'email' => 'alpha-workflow@kaskita.test',
                'member_number' => 'MBR-WF-001',
                'joined_at' => '2026-01-15',
                'password' => 'alpha-secret-pass',
            ]);
            $memberB = $this->createMemberViaAdminEndpoint([
                'name' => 'Anggota Alur Beta',
                'email' => 'beta-workflow@kaskita.test',
                'member_number' => 'MBR-WF-002',
                'joined_at' => '2026-02-01',
                'password' => 'beta-secret-pass',
            ]);

            // 2. Admin creates a draft bill targeting both members.
            $this->post(route('admin.bills.store'), [
                'title' => 'Iuran Juli Draft Awal',
                'description' => 'Tagihan awal sebelum penyesuaian.',
                'amount' => '75000.50',
                'due_date' => '2026-07-15',
                'member_ids' => [$memberA->id, $memberB->id],
            ])->assertRedirect();

            $bill = Bill::query()->where('title', 'Iuran Juli Draft Awal')->firstOrFail();
            $this->assertSame('draft', $bill->status);
            $this->assertNull($bill->published_at);
            $this->assertDatabaseCount('bill_members', 2);

            $obligationA = BillMember::query()
                ->where('bill_id', $bill->id)
                ->where('member_id', $memberA->id)
                ->firstOrFail();
            $obligationB = BillMember::query()
                ->where('bill_id', $bill->id)
                ->where('member_id', $memberB->id)
                ->firstOrFail();

            // 3. Admin edits draft title and decimal amount before publication.
            $this->put(route('admin.bills.update', $bill), [
                'title' => 'Iuran Juli 2026 Final',
                'description' => 'Tagihan final dengan nominal desimal.',
                'amount' => '82500.75',
                'due_date' => '2026-07-15',
                'member_ids' => [$memberA->id, $memberB->id],
            ])
                ->assertRedirect(route('admin.bills.show', $bill))
                ->assertSessionHas('status');

            $bill->refresh();
            $this->assertSame('Iuran Juli 2026 Final', $bill->title);
            $this->assertSame('82500.75', (string) $bill->amount);
            $this->assertSame('draft', $bill->status);
            $this->assertDatabaseHas('bill_members', ['id' => $obligationA->id, 'status' => 'unpaid']);
            $this->assertDatabaseHas('bill_members', ['id' => $obligationB->id, 'status' => 'unpaid']);

            // 4. Draft bill is excluded from published admin metrics and hidden from member views.
            $this->get(route('admin.dashboard'))
                ->assertOk()
                ->assertViewHas('summary', [
                    'active_members_count' => 2,
                    'total_members_count' => 2,
                    'active_bills_count' => 0,
                    'unpaid_obligations_count' => 0,
                    'unpaid_obligations_amount' => '0.00',
                    'pending_payments_count' => 0,
                    'verified_payments_count' => 0,
                    'verified_income_amount' => '0.00',
                ]);

            $this->get(route('admin.financial-summary.index'))
                ->assertOk()
                ->assertViewHas('summary', [
                    'total_target_amount' => '0.00',
                    'total_verified_income' => '0.00',
                    'verified_payments_count' => 0,
                    'total_unpaid_amount' => '0.00',
                    'unpaid_obligations_count' => 0,
                    'paid_obligations_count' => 0,
                ]);

            $this->switchActorViaLogin($memberA->user->email, 'alpha-secret-pass', $memberA->user);

            $draftMemberDashboard = $this->get(route('member.dashboard'))->assertOk();
            $draftMemberDashboard->assertViewHas('summary', [
                'unpaid_obligations_count' => 0,
                'unpaid_obligations_amount' => '0.00',
                'overdue_obligations_count' => 0,
                'due_soon_obligations_count' => 0,
                'pending_payments_count' => 0,
                'paid_obligations_count' => 0,
                'verified_paid_amount' => '0.00',
            ]);
            $this->assertCount(0, $draftMemberDashboard->viewData('priorityBills'));
            $this->get(route('member.bills.index'))
                ->assertOk()
                ->assertDontSee('Iuran Juli 2026 Final');
            $this->get(route('member.bills.show', $obligationA))->assertNotFound();

            // 5. Admin publishes the bill.
            $this->switchActorViaLogin($admin->email, 'admin-secret-pass', $admin);

            $this->patch(route('admin.bills.publish', $bill))
                ->assertRedirect(route('admin.bills.show', $bill))
                ->assertSessionHas('status');

            $bill->refresh();
            $this->assertSame('published', $bill->status);
            $this->assertNotNull($bill->published_at);

            // 6. Member A logs in and sees the published obligation on Member Dashboard and Member Bills.
            $this->switchActorViaLogin($memberA->user->email, 'alpha-secret-pass', $memberA->user);

            $memberADashboardPublished = $this->get(route('member.dashboard'))->assertOk();
            $memberADashboardPublished->assertViewHas('summary', [
                'unpaid_obligations_count' => 1,
                'unpaid_obligations_amount' => '82500.75',
                'overdue_obligations_count' => 0,
                'due_soon_obligations_count' => 1,
                'pending_payments_count' => 0,
                'paid_obligations_count' => 0,
                'verified_paid_amount' => '0.00',
            ]);
            $this->assertSame([$obligationA->id], $memberADashboardPublished->viewData('priorityBills')->pluck('id')->all());

            $this->get(route('member.bills.index'))
                ->assertOk()
                ->assertSee('Iuran Juli 2026 Final')
                ->assertSee(route('member.bills.show', $obligationA));

            // 7. Member A submits a valid JPG payment proof.
            $this->post(route('member.bills.payments.store', $obligationA), [
                'proof' => UploadedFile::fake()->image('attempt-1.jpg', 200, 150),
            ])
                ->assertRedirect(route('member.bills.show', $obligationA))
                ->assertSessionHas('status')
                ->assertSessionHasNoErrors();

            // 8. Verify pending status, unpaid obligation, and duplicate pending upload prevention.
            $firstPayment = Payment::query()->where('bill_member_id', $obligationA->id)->firstOrFail();
            $this->assertSame('pending', $firstPayment->status);
            $this->assertSame('82500.75', (string) $firstPayment->amount);
            $this->assertSame('unpaid', $obligationA->fresh()->status);
            Storage::disk('local')->assertExists($firstPayment->proof_path);
            $this->assertSame([], Storage::disk('public')->allFiles());

            $this->post(route('member.bills.payments.store', $obligationA), [
                'proof' => UploadedFile::fake()->image('duplicate-while-pending.jpg', 120, 120),
            ])
                ->assertRedirect(route('member.bills.show', $obligationA))
                ->assertSessionHas('error');

            $this->assertDatabaseCount('payments', 1);
            $this->assertCount(1, Storage::disk('local')->allFiles());

            // 9. Admin reviews pending payment in queue and accesses private proof.
            $this->switchActorViaLogin($admin->email, 'admin-secret-pass', $admin);

            $this->get(route('admin.payments.index'))
                ->assertOk()
                ->assertSee('Anggota Alur Alpha')
                ->assertSee('Iuran Juli 2026 Final')
                ->assertSee(route('admin.payments.show', $firstPayment));

            $this->get(route('admin.payments.show', $firstPayment))
                ->assertOk()
                ->assertSee(route('admin.payments.proof', $firstPayment));

            $adminFirstProof = $this->get(route('admin.payments.proof', $firstPayment));
            $adminFirstProof->assertOk();
            $adminFirstProof->assertHeader('Content-Type', 'image/jpeg');
            $adminFirstProof->assertHeader('X-Content-Type-Options', 'nosniff');

            // 10. Admin rejects first payment with a valid mandatory reason.
            $rejectionReason = 'Nominal transfer pada bukti pertama tidak terbaca jelas.';

            $this->patch(route('admin.payments.reject', $firstPayment), [
                'rejection_reason' => $rejectionReason,
            ])
                ->assertRedirect(route('admin.payments.show', $firstPayment))
                ->assertSessionHas('status');

            $firstPayment->refresh();
            $this->assertSame('rejected', $firstPayment->status);
            $this->assertSame($admin->id, $firstPayment->reviewed_by);
            $this->assertNotNull($firstPayment->reviewed_at);
            $this->assertSame($rejectionReason, $firstPayment->rejection_reason);
            $this->assertSame('unpaid', $obligationA->fresh()->status);

            // 11. Member A sees rejection reason on bill detail & payment history and can still open rejected proof.
            $this->switchActorViaLogin($memberA->user->email, 'alpha-secret-pass', $memberA->user);

            $this->get(route('member.bills.show', $obligationA))
                ->assertOk()
                ->assertSee($rejectionReason)
                ->assertSee('Ditolak');

            $this->get(route('member.payments.index'))
                ->assertOk()
                ->assertSee('Iuran Juli 2026 Final')
                ->assertSee($rejectionReason)
                ->assertSee(route('member.payments.proof', $firstPayment));

            $this->get(route('member.payments.proof', $firstPayment))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg');

            // 12 & 13. Member A resubmits a valid PNG with metadata and verifies server-side sanitization.
            Carbon::setTestNow(Carbon::create(2026, 7, 11, 10, 30, 0));

            $metadataMarker = 'WORKFLOW_UNTRUSTED_PNG_COMMENT';
            $originalPngBytes = $this->buildValidPngWithTextChunk(140, 90, $metadataMarker);
            $this->assertStringContainsString($metadataMarker, $originalPngBytes);

            $this->post(route('member.bills.payments.store', $obligationA), [
                'proof' => UploadedFile::fake()->createWithContent('attempt-2-sanitized.png', $originalPngBytes),
            ])
                ->assertRedirect(route('member.bills.show', $obligationA))
                ->assertSessionHas('status')
                ->assertSessionHasNoErrors();

            $secondPayment = Payment::query()
                ->where('bill_member_id', $obligationA->id)
                ->where('id', '!=', $firstPayment->id)
                ->firstOrFail();

            $this->assertSame('pending', $secondPayment->status);
            $this->assertSame('82500.75', (string) $secondPayment->amount);
            Storage::disk('local')->assertExists($firstPayment->proof_path);
            Storage::disk('local')->assertExists($secondPayment->proof_path);
            $this->assertSame([], Storage::disk('public')->allFiles());

            $storedPngBytes = Storage::disk('local')->get($secondPayment->proof_path);
            $this->assertIsString($storedPngBytes);
            $this->assertNotSame($originalPngBytes, $storedPngBytes);
            $this->assertStringNotContainsString($metadataMarker, $storedPngBytes);

            $redecodedPng = @imagecreatefromstring($storedPngBytes);
            $this->assertNotFalse($redecodedPng);
            $this->assertSame(140, imagesx($redecodedPng));
            $this->assertSame(90, imagesy($redecodedPng));
            imagedestroy($redecodedPng);

            // 14 & 15. Admin inspects sanitized PNG proof and verifies second payment.
            $this->switchActorViaLogin($admin->email, 'admin-secret-pass', $admin);

            $this->get(route('admin.payments.proof', $secondPayment))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png')
                ->assertHeader('X-Content-Type-Options', 'nosniff');

            $this->patch(route('admin.payments.verify', $secondPayment))
                ->assertRedirect(route('admin.payments.show', $secondPayment))
                ->assertSessionHas('status');

            $firstPayment->refresh();
            $secondPayment->refresh();
            $obligationA->refresh();
            $obligationB->refresh();

            $this->assertSame('rejected', $firstPayment->status);
            $this->assertSame('verified', $secondPayment->status);
            $this->assertSame($admin->id, $secondPayment->reviewed_by);
            $this->assertNotNull($secondPayment->reviewed_at);
            $this->assertNull($secondPayment->rejection_reason);
            $this->assertSame('paid', $obligationA->status);
            $this->assertSame('unpaid', $obligationB->status);
            $this->assertDatabaseCount('payments', 2);

            // Admin can still access both proof files in history.
            $this->get(route('admin.payments.proof', $firstPayment))->assertOk();
            $this->get(route('admin.payments.proof', $secondPayment))->assertOk();

            // 16. Verify cross-module consistency across all admin and member read surfaces.
            // 16a. Admin Dashboard.
            $this->get(route('admin.dashboard'))
                ->assertOk()
                ->assertViewHas('summary', [
                    'active_members_count' => 2,
                    'total_members_count' => 2,
                    'active_bills_count' => 1,
                    'unpaid_obligations_count' => 1,
                    'unpaid_obligations_amount' => '82500.75',
                    'pending_payments_count' => 0,
                    'verified_payments_count' => 1,
                    'verified_income_amount' => '82500.75',
                ]);

            // 16b & 16c. Financial Summary global & per-bill.
            $financialSummaryResponse = $this->get(route('admin.financial-summary.index'))->assertOk();
            $financialSummaryResponse->assertViewHas('summary', [
                'total_target_amount' => '165001.50',
                'total_verified_income' => '82500.75',
                'verified_payments_count' => 1,
                'total_unpaid_amount' => '82500.75',
                'unpaid_obligations_count' => 1,
                'paid_obligations_count' => 1,
            ]);

            $summaryBills = $financialSummaryResponse->viewData('bills');
            $this->assertCount(1, $summaryBills);
            $billRow = $summaryBills->items()[0];
            $this->assertSame($bill->id, $billRow->id);
            $this->assertSame(2, (int) $billRow->recipients_count);
            $this->assertSame(1, (int) $billRow->paid_count);
            $this->assertSame(1, (int) $billRow->unpaid_count);
            $this->assertSame('165001.50', (string) $billRow->target_amount);
            $this->assertSame('82500.75', (string) $billRow->verified_income);
            $this->assertSame('82500.75', (string) $billRow->unpaid_amount);

            // 16d. Admin Bill Detail.
            $this->get(route('admin.bills.show', $bill))
                ->assertOk()
                ->assertViewHas('summary', [
                    'total' => 2,
                    'paid' => 1,
                    'unpaid' => 1,
                    'cancelled' => 0,
                ])
                ->assertSee('Anggota Alur Alpha')
                ->assertSee('Anggota Alur Beta');

            // 16e & 16f. Member A Dashboard & Payment History (both attempts preserved and proofs accessible).
            $this->switchActorViaLogin($memberA->user->email, 'alpha-secret-pass', $memberA->user);

            $memberADashboardFinal = $this->get(route('member.dashboard'))->assertOk();
            $memberADashboardFinal->assertViewHas('summary', [
                'unpaid_obligations_count' => 0,
                'unpaid_obligations_amount' => '0.00',
                'overdue_obligations_count' => 0,
                'due_soon_obligations_count' => 0,
                'pending_payments_count' => 0,
                'paid_obligations_count' => 1,
                'verified_paid_amount' => '82500.75',
            ]);
            $this->assertCount(0, $memberADashboardFinal->viewData('priorityBills'));
            $this->assertSame(
                [$secondPayment->id, $firstPayment->id],
                $memberADashboardFinal->viewData('recentPayments')->pluck('id')->all()
            );

            $this->get(route('member.payments.index'))
                ->assertOk()
                ->assertSeeInOrder([
                    route('member.payments.proof', $secondPayment),
                    route('member.payments.proof', $firstPayment),
                ])
                ->assertSee('Terverifikasi')
                ->assertSee('Ditolak')
                ->assertSee($rejectionReason);

            $this->get(route('member.payments.proof', $firstPayment))->assertOk();
            $this->get(route('member.payments.proof', $secondPayment))->assertOk();

            // 16g. Member B Dashboard still shows unpaid obligation and zero verified payments.
            $this->switchActorViaLogin($memberB->user->email, 'beta-secret-pass', $memberB->user);

            $memberBDashboard = $this->get(route('member.dashboard'))->assertOk();
            $memberBDashboard->assertViewHas('summary', [
                'unpaid_obligations_count' => 1,
                'unpaid_obligations_amount' => '82500.75',
                'overdue_obligations_count' => 0,
                'due_soon_obligations_count' => 1,
                'pending_payments_count' => 0,
                'paid_obligations_count' => 0,
                'verified_paid_amount' => '0.00',
            ]);
            $this->assertSame([$obligationB->id], $memberBDashboard->viewData('priorityBills')->pluck('id')->all());
            $this->assertCount(0, $memberBDashboard->viewData('recentPayments'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_member_deactivation_and_reactivation_lifecycle_preserves_financial_integrity(): void
    {
        Storage::fake('local');

        try {
            Carbon::setTestNow(Carbon::create(2026, 8, 5, 9, 0, 0));

            $admin = User::factory()->admin()->create([
                'email' => 'admin-lifecycle@kaskita.test',
                'password' => 'admin-lifecycle-pass',
            ]);

            // 1. Admin logs in and creates two active members.
            $this->switchActorViaLogin($admin->email, 'admin-lifecycle-pass', $admin);

            $memberA = $this->createMemberViaAdminEndpoint([
                'name' => 'Anggota Tetap Aktif',
                'email' => 'active-lifecycle@kaskita.test',
                'member_number' => 'MBR-LC-001',
                'joined_at' => '2026-01-10',
                'password' => 'active-member-pass',
            ]);
            $memberB = $this->createMemberViaAdminEndpoint([
                'name' => 'Anggota Siklus Nonaktif',
                'email' => 'inactive-lifecycle@kaskita.test',
                'member_number' => 'MBR-LC-002',
                'joined_at' => '2026-01-20',
                'password' => 'member-b-original-pass',
            ]);

            // 2. Admin creates one published bill and one draft bill targeting both members.
            $this->post(route('admin.bills.store'), [
                'title' => 'Iuran Publikasi Lifecycle',
                'description' => 'Tagihan terpublikasi sebelum penonaktifan.',
                'amount' => '60000.25',
                'due_date' => '2026-08-20',
                'member_ids' => [$memberA->id, $memberB->id],
            ])->assertRedirect();

            $publishedBill = Bill::query()->where('title', 'Iuran Publikasi Lifecycle')->firstOrFail();

            $this->patch(route('admin.bills.publish', $publishedBill))
                ->assertRedirect(route('admin.bills.show', $publishedBill))
                ->assertSessionHas('status');

            $this->post(route('admin.bills.store'), [
                'title' => 'Iuran Draft Lifecycle',
                'description' => 'Draft yang menunggu publikasi.',
                'amount' => '45000.50',
                'due_date' => '2026-08-25',
                'member_ids' => [$memberA->id, $memberB->id],
            ])->assertRedirect();

            $draftBill = Bill::query()->where('title', 'Iuran Draft Lifecycle')->firstOrFail();

            $publishedObligationB = BillMember::query()
                ->where('bill_id', $publishedBill->id)
                ->where('member_id', $memberB->id)
                ->firstOrFail();

            // 3. Member B logs in and submits a pending payment proof on the published bill.
            $this->switchActorViaLogin($memberB->user->email, 'member-b-original-pass', $memberB->user);

            $this->post(route('member.bills.payments.store', $publishedObligationB), [
                'proof' => UploadedFile::fake()->image('member-b-historical.jpg', 180, 140),
            ])
                ->assertRedirect(route('member.bills.show', $publishedObligationB))
                ->assertSessionHas('status');

            $historicalPayment = Payment::query()
                ->where('bill_member_id', $publishedObligationB->id)
                ->firstOrFail();

            $this->assertSame('pending', $historicalPayment->status);
            $this->assertSame('unpaid', $publishedObligationB->fresh()->status);
            Storage::disk('local')->assertExists($historicalPayment->proof_path);

            // 4. Admin deactivates Member B.
            $this->switchActorViaLogin($admin->email, 'admin-lifecycle-pass', $admin);

            $this->patch(route('admin.members.deactivate', $memberB))
                ->assertRedirect(route('admin.members.show', $memberB))
                ->assertSessionHas('status');

            $memberB->refresh();
            $memberB->user->refresh();
            $this->assertSame('inactive', $memberB->membership_status);
            $this->assertNotNull($memberB->left_at);
            $this->assertFalse($memberB->user->is_active);
            $this->assertNull($memberB->user->remember_token);

            // 5. Member B's existing session is invalidated and subsequent login is rejected.
            $this->actingAs($memberB->user)
                ->get(route('member.dashboard'))
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');
            $this->assertGuest();

            $this->from(route('login'))
                ->post(route('login.store'), [
                    'email' => $memberB->user->email,
                    'password' => 'member-b-original-pass',
                ])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');
            $this->assertGuest();

            // 6. Draft bill cannot be published while it still includes inactive Member B.
            $this->switchActorViaLogin($admin->email, 'admin-lifecycle-pass', $admin);

            $this->patch(route('admin.bills.publish', $draftBill))
                ->assertRedirect(route('admin.bills.show', $draftBill))
                ->assertSessionHas('error');

            $draftBill->refresh();
            $this->assertSame('draft', $draftBill->status);
            $this->assertNull($draftBill->published_at);

            // 7. Admin edits draft bill to remove inactive Member B, keeping only active Member A.
            $this->put(route('admin.bills.update', $draftBill), [
                'title' => 'Iuran Draft Lifecycle',
                'description' => 'Draft setelah membersihkan penerima nonaktif.',
                'amount' => '45000.50',
                'due_date' => '2026-08-25',
                'member_ids' => [$memberA->id],
            ])
                ->assertRedirect(route('admin.bills.show', $draftBill))
                ->assertSessionHas('status');

            $this->assertSame(
                [$memberA->id],
                $draftBill->billMembers()->pluck('member_id')->map(fn ($id): int => (int) $id)->all()
            );

            // 8. Publishing the edited draft now succeeds and only active Member A receives an obligation.
            $this->patch(route('admin.bills.publish', $draftBill))
                ->assertRedirect(route('admin.bills.show', $draftBill))
                ->assertSessionHas('status');

            $draftBill->refresh();
            $this->assertSame('published', $draftBill->status);
            $this->assertNotNull($draftBill->published_at);
            $this->assertDatabaseHas('bill_members', [
                'bill_id' => $draftBill->id,
                'member_id' => $memberA->id,
                'status' => 'unpaid',
            ]);
            $this->assertDatabaseMissing('bill_members', [
                'bill_id' => $draftBill->id,
                'member_id' => $memberB->id,
            ]);

            // 9 & 10. Historical pending payment from inactive Member B remains in review queue and can be verified.
            $this->get(route('admin.payments.index'))
                ->assertOk()
                ->assertSee('Anggota Siklus Nonaktif')
                ->assertSee('Iuran Publikasi Lifecycle')
                ->assertSee(route('admin.payments.show', $historicalPayment));

            $this->get(route('admin.payments.proof', $historicalPayment))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg');

            $this->patch(route('admin.payments.verify', $historicalPayment))
                ->assertRedirect(route('admin.payments.show', $historicalPayment))
                ->assertSessionHas('status');

            $historicalPayment->refresh();
            $publishedObligationB->refresh();
            $this->assertSame('verified', $historicalPayment->status);
            $this->assertSame($admin->id, $historicalPayment->reviewed_by);
            $this->assertNotNull($historicalPayment->reviewed_at);
            $this->assertSame('paid', $publishedObligationB->status);

            // 11. Verified income from historical payment is reflected in Admin Dashboard and Financial Summary.
            $this->get(route('admin.dashboard'))
                ->assertOk()
                ->assertViewHas('summary', [
                    'active_members_count' => 1,
                    'total_members_count' => 2,
                    'active_bills_count' => 2,
                    'unpaid_obligations_count' => 2,
                    'unpaid_obligations_amount' => '105000.75',
                    'pending_payments_count' => 0,
                    'verified_payments_count' => 1,
                    'verified_income_amount' => '60000.25',
                ]);

            $this->get(route('admin.financial-summary.index'))
                ->assertOk()
                ->assertViewHas('summary', [
                    'total_target_amount' => '165001.00',
                    'total_verified_income' => '60000.25',
                    'verified_payments_count' => 1,
                    'total_unpaid_amount' => '105000.75',
                    'unpaid_obligations_count' => 2,
                    'paid_obligations_count' => 1,
                ]);

            // 12. Admin reactivates Member B.
            $this->patch(route('admin.members.activate', $memberB))
                ->assertRedirect(route('admin.members.show', $memberB))
                ->assertSessionHas('status');

            $memberB->refresh();
            $memberB->user->refresh();
            $this->assertSame('active', $memberB->membership_status);
            $this->assertNull($memberB->left_at);
            $this->assertTrue($memberB->user->is_active);

            // 13 & 14. Member B logs back in with original password and sees historical paid bill and payment history.
            $this->switchActorViaLogin($memberB->user->email, 'member-b-original-pass', $memberB->user);

            $memberBDashboard = $this->get(route('member.dashboard'))->assertOk();
            $memberBDashboard->assertViewHas('summary', [
                'unpaid_obligations_count' => 0,
                'unpaid_obligations_amount' => '0.00',
                'overdue_obligations_count' => 0,
                'due_soon_obligations_count' => 0,
                'pending_payments_count' => 0,
                'paid_obligations_count' => 1,
                'verified_paid_amount' => '60000.25',
            ]);
            $this->assertCount(0, $memberBDashboard->viewData('priorityBills'));
            $this->assertSame([$historicalPayment->id], $memberBDashboard->viewData('recentPayments')->pluck('id')->all());

            $this->get(route('member.bills.index'))
                ->assertOk()
                ->assertSee('Iuran Publikasi Lifecycle')
                ->assertDontSee('Iuran Draft Lifecycle');

            $this->get(route('member.bills.show', $publishedObligationB))
                ->assertOk()
                ->assertSee('Lunas')
                ->assertSee('Terverifikasi');

            $this->get(route('member.payments.index'))
                ->assertOk()
                ->assertSee('Iuran Publikasi Lifecycle')
                ->assertSee('Terverifikasi')
                ->assertSee(route('member.payments.proof', $historicalPayment));

            $this->get(route('member.payments.proof', $historicalPayment))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cross_module_member_authorization_denials_leave_database_and_storage_unchanged(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create([
            'email' => 'admin-authz@kaskita.test',
            'password' => 'admin-authz-pass',
        ]);

        $this->switchActorViaLogin($admin->email, 'admin-authz-pass', $admin);

        $memberA = $this->createMemberViaAdminEndpoint([
            'name' => 'Pemilik Sah Alpha',
            'email' => 'owner-alpha@kaskita.test',
            'member_number' => 'MBR-AZ-001',
            'joined_at' => '2026-01-10',
            'password' => 'owner-alpha-pass',
        ]);
        $memberB = $this->createMemberViaAdminEndpoint([
            'name' => 'Pengakses Lain Beta',
            'email' => 'other-beta@kaskita.test',
            'member_number' => 'MBR-AZ-002',
            'joined_at' => '2026-01-12',
            'password' => 'other-beta-pass',
        ]);

        $this->post(route('admin.bills.store'), [
            'title' => 'Iuran Proteksi Lintas Modul',
            'description' => 'Tagihan untuk verifikasi isolasi akses lintas modul.',
            'amount' => '55000.25',
            'due_date' => now()->addDays(5)->toDateString(),
            'member_ids' => [$memberA->id, $memberB->id],
        ])->assertRedirect();

        $bill = Bill::query()->where('title', 'Iuran Proteksi Lintas Modul')->firstOrFail();
        $this->patch(route('admin.bills.publish', $bill))->assertRedirect();

        $obligationA = BillMember::query()
            ->where('bill_id', $bill->id)
            ->where('member_id', $memberA->id)
            ->firstOrFail();
        $obligationB = BillMember::query()
            ->where('bill_id', $bill->id)
            ->where('member_id', $memberB->id)
            ->firstOrFail();

        // Member A submits a genuine payment proof.
        $this->switchActorViaLogin($memberA->user->email, 'owner-alpha-pass', $memberA->user);

        $this->post(route('member.bills.payments.store', $obligationA), [
            'proof' => UploadedFile::fake()->image('alpha-private-proof.jpg', 150, 120),
        ])->assertRedirect(route('member.bills.show', $obligationA));

        $paymentA = Payment::query()->where('bill_member_id', $obligationA->id)->firstOrFail();
        $initialFiles = Storage::disk('local')->allFiles();
        $this->assertCount(1, $initialFiles);

        // Member B attempts cross-member proof access, submission spoofing, and query parameter tampering.
        $this->switchActorViaLogin($memberB->user->email, 'other-beta-pass', $memberB->user);

        $this->get(route('member.payments.proof', $paymentA))->assertForbidden();

        $this->post(route('member.bills.payments.store', $obligationA), [
            'proof' => UploadedFile::fake()->image('beta-forged-upload.jpg', 150, 120),
        ])->assertForbidden();

        $tamperedDashboard = $this->get(route('member.dashboard', ['member_id' => $memberA->id]))->assertOk();
        $tamperedDashboard->assertViewHas('summary', [
            'unpaid_obligations_count' => 1,
            'unpaid_obligations_amount' => '55000.25',
            'overdue_obligations_count' => 0,
            'due_soon_obligations_count' => 1,
            'pending_payments_count' => 0,
            'paid_obligations_count' => 0,
            'verified_paid_amount' => '0.00',
        ]);
        $this->assertSame([$obligationB->id], $tamperedDashboard->viewData('priorityBills')->pluck('id')->all());
        $this->assertCount(0, $tamperedDashboard->viewData('recentPayments'));
        $tamperedDashboard->assertDontSee(route('member.bills.show', $obligationA));

        $tamperedHistory = $this->get(route('member.payments.index', ['member_id' => $memberA->id]))->assertOk();
        $tamperedHistory->assertDontSee(route('member.payments.proof', $paymentA));
        $tamperedHistory->assertSee('Anda belum memiliki riwayat pengajuan pembayaran.');

        // Verify all authorization denials left database and storage completely unchanged.
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame($initialFiles, Storage::disk('local')->allFiles());
        $this->assertSame('unpaid', $obligationA->fresh()->status);
        $this->assertSame('pending', $paymentA->fresh()->status);
    }

    private function switchActorViaLogin(string $email, string $password, User $expectedUser): void
    {
        if (auth()->check()) {
            $this->post(route('logout'))->assertRedirect('/');
            $this->assertGuest();
        }

        $this->post(route('login.store'), [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($expectedUser);
    }

    /**
     * @param  array{name: string, email: string, member_number: string, joined_at: string, password: string}  $attributes
     */
    private function createMemberViaAdminEndpoint(array $attributes): Member
    {
        $this->post(route('admin.members.store'), [
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'member_number' => $attributes['member_number'],
            'joined_at' => $attributes['joined_at'],
            'password' => $attributes['password'],
            'password_confirmation' => $attributes['password'],
        ])
            ->assertRedirect()
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        return Member::query()
            ->with('user')
            ->where('member_number', $attributes['member_number'])
            ->firstOrFail();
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
}
