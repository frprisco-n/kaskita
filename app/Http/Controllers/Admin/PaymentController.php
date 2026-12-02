<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPaymentRequest;
use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['pending', 'verified', 'rejected', 'all'], true)
            ? $rawStatus
            : 'pending';

        $escapedSearch = addcslashes($search, '%_\\');

        $payments = Payment::query()
            ->with([
                'billMember.bill',
                'billMember.member.user:id,name',
                'reviewer:id,name',
            ])
            ->when($status !== 'all', function ($query) use ($status): void {
                $query->where('status', $status);
            })
            ->when($search !== '', function ($query) use ($escapedSearch): void {
                $query->whereHas('billMember', function ($billMemberQuery) use ($escapedSearch): void {
                    $billMemberQuery
                        ->whereHas('bill', function ($billQuery) use ($escapedSearch): void {
                            $billQuery->where('title', 'like', "%{$escapedSearch}%");
                        })
                        ->orWhereHas('member', function ($memberQuery) use ($escapedSearch): void {
                            $memberQuery
                                ->where('member_number', 'like', "%{$escapedSearch}%")
                                ->orWhereHas('user', function ($userQuery) use ($escapedSearch): void {
                                    $userQuery->where('name', 'like', "%{$escapedSearch}%");
                                });
                        });
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== 'pending' ? $status : null,
            ], fn (?string $value): bool => $value !== null));

        return view('admin.payments.index', [
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(Payment $payment): View
    {
        $payment->load([
            'billMember.bill',
            'billMember.member.user:id,name',
            'billMember.payments' => function ($query): void {
                $query->with('reviewer:id,name')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');
            },
            'reviewer:id,name',
        ]);

        $proofDisplay = $this->resolveProofDisplayMetadata($payment->proof_path);

        return view('admin.payments.show', [
            'payment' => $payment,
            'billMember' => $payment->billMember,
            'bill' => $payment->billMember?->bill,
            'member' => $payment->billMember?->member,
            'historyPayments' => $payment->billMember?->payments ?? collect(),
            'proofExists' => $proofDisplay['exists'],
            'proofKind' => $proofDisplay['kind'],
        ]);
    }

    public function proof(Payment $payment): Response
    {
        $proofPath = $payment->proof_path;

        abort_unless($this->isValidStoredProofPath($proofPath), 404);

        $mimeType = Storage::disk('local')->mimeType($proofPath);

        $fileMeta = match ($mimeType) {
            'image/jpeg' => ['extension' => 'jpg', 'disposition' => 'inline'],
            'image/png' => ['extension' => 'png', 'disposition' => 'inline'],
            'application/pdf' => ['extension' => 'pdf', 'disposition' => 'attachment'],
            default => null,
        };

        abort_unless($fileMeta !== null, 404);

        $downloadFilename = sprintf('bukti-pembayaran-%d.%s', $payment->id, $fileMeta['extension']);

        return Storage::disk('local')->response($proofPath, $downloadFilename, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ], $fileMeta['disposition']);
    }

    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        $adminId = (int) $request->user()->id;

        try {
            $errorMessage = DB::transaction(function () use ($payment, $adminId): ?string {
                $lockedBillMember = BillMember::query()
                    ->whereKey($payment->bill_member_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedBill = Bill::query()
                    ->whereKey($lockedBillMember->bill_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedPayment = Payment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedPayment->status === 'verified') {
                    return 'Pengajuan pembayaran ini sudah diverifikasi sebelumnya.';
                }

                if ($lockedPayment->status === 'rejected') {
                    return 'Pengajuan pembayaran ini sudah ditolak sebelumnya dan tidak dapat diverifikasi.';
                }

                if ($lockedPayment->status !== 'pending') {
                    return 'Hanya pengajuan pembayaran yang menunggu verifikasi yang dapat diverifikasi.';
                }

                if ($lockedBill->status !== 'published') {
                    return 'Pembayaran untuk tagihan yang tidak dipublikasikan tidak dapat diverifikasi.';
                }

                $hasOtherVerifiedPayment = $lockedBillMember->payments()
                    ->where('status', 'verified')
                    ->whereKeyNot($lockedPayment->id)
                    ->lockForUpdate()
                    ->exists();

                if ($hasOtherVerifiedPayment || $lockedBillMember->status === 'paid') {
                    abort(409, 'Kewajiban tagihan ini sudah memiliki pembayaran terverifikasi.');
                }

                if ($lockedBillMember->status !== 'unpaid') {
                    return 'Kewajiban tagihan ini tidak memenuhi syarat untuk diverifikasi.';
                }

                $lockedPayment->forceFill([
                    'status' => 'verified',
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                ])->save();

                $lockedBillMember->forceFill([
                    'status' => 'paid',
                ])->save();

                return null;
            });
        } catch (QueryException $exception) {
            if ($this->isDuplicateVerifiedConstraintViolation($exception)) {
                return redirect()
                    ->route('admin.payments.show', $payment)
                    ->with('error', 'Kewajiban tagihan ini sudah memiliki pembayaran terverifikasi.');
            }

            throw $exception;
        }

        if ($errorMessage !== null) {
            return redirect()
                ->route('admin.payments.show', $payment)
                ->with('error', $errorMessage);
        }

        return redirect()
            ->route('admin.payments.show', $payment)
            ->with('status', 'Pembayaran berhasil diverifikasi dan kewajiban anggota ditandai lunas.');
    }

    public function reject(RejectPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validated();
        $adminId = (int) $request->user()->id;

        $errorMessage = DB::transaction(function () use ($payment, $validated, $adminId): ?string {
            $lockedBillMember = BillMember::query()
                ->whereKey($payment->bill_member_id)
                ->lockForUpdate()
                ->firstOrFail();

            Bill::query()
                ->whereKey($lockedBillMember->bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status === 'verified') {
                return 'Pengajuan pembayaran ini sudah diverifikasi dan tidak dapat ditolak.';
            }

            if ($lockedPayment->status === 'rejected') {
                return 'Pengajuan pembayaran ini sudah ditolak sebelumnya.';
            }

            if ($lockedPayment->status !== 'pending') {
                return 'Hanya pengajuan pembayaran yang menunggu verifikasi yang dapat ditolak.';
            }

            if ($lockedBillMember->status === 'paid') {
                abort(409, 'Kewajiban tagihan ini sudah berstatus lunas sehingga pengajuan tidak dapat ditolak.');
            }

            $lockedPayment->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ])->save();

            return null;
        });

        if ($errorMessage !== null) {
            return redirect()
                ->route('admin.payments.show', $payment)
                ->with('error', $errorMessage);
        }

        return redirect()
            ->route('admin.payments.show', $payment)
            ->with('status', 'Pengajuan pembayaran ditolak. Anggota dapat mengirim ulang bukti pembayaran baru.');
    }

    /**
     * @return array{exists: bool, kind: ?string}
     */
    private function resolveProofDisplayMetadata(mixed $proofPath): array
    {
        if (! $this->isValidStoredProofPath($proofPath)) {
            return ['exists' => false, 'kind' => null];
        }

        $mimeType = Storage::disk('local')->mimeType($proofPath);

        return match ($mimeType) {
            'image/jpeg', 'image/png' => ['exists' => true, 'kind' => 'image'],
            'application/pdf' => ['exists' => true, 'kind' => 'pdf'],
            default => ['exists' => false, 'kind' => null],
        };
    }

    private function isValidStoredProofPath(mixed $proofPath): bool
    {
        return is_string($proofPath)
            && $proofPath !== ''
            && ! str_contains($proofPath, '..')
            && ! str_starts_with($proofPath, '/')
            && ! str_starts_with($proofPath, '\\')
            && Storage::disk('local')->exists($proofPath);
    }

    private function isDuplicateVerifiedConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000'
            && (int) $driverCode === 1062
            && str_contains($exception->getMessage(), 'payments_one_verified_per_bill_member');
    }
}
