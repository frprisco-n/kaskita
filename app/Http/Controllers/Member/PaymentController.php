<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\StorePaymentRequest;
use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use finfo;
use GdImage;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentController extends Controller
{
    private const int MAX_PNG_WIDTH = 6000;

    private const int MAX_PNG_HEIGHT = 6000;

    private const int MAX_PNG_TOTAL_PIXELS = 12_000_000;

    public function index(Request $request): View
    {
        $member = $this->resolveActiveMember($request);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'pending', 'verified', 'rejected'], true)
            ? $rawStatus
            : 'all';

        $escapedSearch = addcslashes($search, '%_\\');

        $payments = Payment::query()
            ->with(['billMember.bill'])
            ->whereHas('billMember', function ($billMemberQuery) use ($member, $search, $escapedSearch): void {
                $billMemberQuery
                    ->where('member_id', $member->id)
                    ->whereHas('bill', function ($billQuery) use ($search, $escapedSearch): void {
                        $billQuery->where('status', 'published')
                            ->when($search !== '', function ($query) use ($escapedSearch): void {
                                $query->where('title', 'like', "%{$escapedSearch}%");
                            });
                    });
            })
            ->when($status !== 'all', function ($query) use ($status): void {
                $query->where('status', $status);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== 'all' ? $status : null,
            ], fn (?string $value): bool => $value !== null));

        return view('member.payments.index', [
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function store(StorePaymentRequest $request, BillMember $billMember): RedirectResponse
    {
        $member = $this->resolveActiveMember($request);
        $file = $request->file('proof');

        abort_unless($file !== null && $file->isValid(), 422);

        $realPath = $file->getRealPath();

        abort_unless(is_string($realPath) && $realPath !== '' && is_file($realPath), 422);

        $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($realPath);

        $extension = match ($detectedMime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
            default => abort(422, 'Format file bukti pembayaran tidak didukung.'),
        };

        $storedPath = null;

        try {
            $errorMessage = DB::transaction(function () use ($billMember, $member, $file, $realPath, $detectedMime, $extension, &$storedPath): ?string {
                $lockedBillMember = BillMember::query()
                    ->whereKey($billMember->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless($lockedBillMember->member_id === $member->id, 403);

                $lockedBill = Bill::query()
                    ->whereKey($lockedBillMember->bill_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless($lockedBill->status === 'published', 404);

                if ($lockedBillMember->status === 'paid') {
                    return 'Tagihan ini sudah berstatus lunas dan tidak memerlukan pengajuan bukti pembayaran baru.';
                }

                if ($lockedBillMember->status !== 'unpaid') {
                    return 'Kewajiban tagihan ini tidak memenuhi syarat untuk pengajuan pembayaran.';
                }

                $activePayments = $lockedBillMember->payments()
                    ->whereIn('status', ['pending', 'verified'])
                    ->lockForUpdate()
                    ->get(['id', 'status']);

                if ($activePayments->contains(fn (Payment $payment): bool => $payment->status === 'verified')) {
                    abort(409, 'Kewajiban tagihan ini memiliki konflik data pembayaran terverifikasi.');
                }

                if ($activePayments->contains(fn (Payment $payment): bool => $payment->status === 'pending')) {
                    return 'Masih terdapat pengajuan pembayaran yang sedang menunggu verifikasi administrator.';
                }

                $directory = 'payment-proofs/bill-member-'.$lockedBillMember->id;
                $filename = Str::uuid()->toString().'.'.$extension;

                if ($detectedMime === 'image/png') {
                    $writtenPath = $this->storeSanitizedPng($realPath, $directory.'/'.$filename);
                } else {
                    $writtenPath = Storage::disk('local')->putFileAs($directory, $file, $filename);
                }

                if ($writtenPath === false) {
                    throw new RuntimeException('Gagal menyimpan file bukti pembayaran ke penyimpanan privat.');
                }

                $storedPath = $writtenPath;

                $payment = new Payment;
                $payment->forceFill([
                    'bill_member_id' => $lockedBillMember->id,
                    'amount' => $lockedBill->amount,
                    'proof_path' => $storedPath,
                    'status' => 'pending',
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'rejection_reason' => null,
                ])->save();

                return null;
            });
        } catch (QueryException $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            if ($this->isDuplicatePendingConstraintViolation($exception)) {
                return redirect()
                    ->route('member.bills.show', $billMember)
                    ->with('error', 'Masih terdapat pengajuan pembayaran yang sedang menunggu verifikasi administrator.');
            }

            throw $exception;
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        if ($errorMessage !== null) {
            return redirect()
                ->route('member.bills.show', $billMember)
                ->with('error', $errorMessage);
        }

        return redirect()
            ->route('member.bills.show', $billMember)
            ->with('status', 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi administrator.');
    }

    public function proof(Request $request, Payment $payment): Response
    {
        $member = $this->resolveActiveMember($request);

        $payment->load(['billMember.bill']);

        abort_unless(
            $payment->billMember !== null && $payment->billMember->member_id === $member->id,
            403
        );

        abort_unless(
            $payment->billMember->bill !== null && $payment->billMember->bill->status === 'published',
            404
        );

        $proofPath = $payment->proof_path;

        abort_unless(
            is_string($proofPath)
                && $proofPath !== ''
                && ! str_contains($proofPath, '..')
                && ! str_starts_with($proofPath, '/')
                && ! str_starts_with($proofPath, '\\')
                && Storage::disk('local')->exists($proofPath),
            404
        );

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

    private function storeSanitizedPng(string $sourcePath, string $targetPath): string
    {
        if (! function_exists('imagecreatefrompng') || ! function_exists('imagepng')) {
            throw ValidationException::withMessages([
                'proof' => 'Pemrosesan gambar PNG tidak tersedia di server.',
            ]);
        }

        $imageInfo = @getimagesize($sourcePath);

        if ($imageInfo === false || ($imageInfo[2] ?? null) !== IMAGETYPE_PNG) {
            throw ValidationException::withMessages([
                'proof' => 'File PNG bukti pembayaran rusak atau tidak valid.',
            ]);
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);

        if (
            $width <= 0
            || $height <= 0
            || $width > self::MAX_PNG_WIDTH
            || $height > self::MAX_PNG_HEIGHT
            || ($width * $height) > self::MAX_PNG_TOTAL_PIXELS
        ) {
            throw ValidationException::withMessages([
                'proof' => 'Dimensi atau resolusi gambar PNG melebihi batas yang diizinkan.',
            ]);
        }

        $sourceImage = null;
        $cleanCanvas = null;
        $tempFile = null;
        $stream = null;

        try {
            $sourceImage = @imagecreatefrompng($sourcePath);

            if ($sourceImage === false) {
                throw ValidationException::withMessages([
                    'proof' => 'File PNG bukti pembayaran rusak atau tidak dapat diproses.',
                ]);
            }

            $cleanCanvas = imagecreatetruecolor($width, $height);

            if ($cleanCanvas === false) {
                throw new RuntimeException('Gagal menyiapkan kanvas gambar PNG baru.');
            }

            imagealphablending($cleanCanvas, false);
            imagesavealpha($cleanCanvas, true);
            $transparent = imagecolorallocatealpha($cleanCanvas, 0, 0, 0, 127);

            if ($transparent === false) {
                throw new RuntimeException('Gagal mengalokasikan kanal transparansi PNG.');
            }

            imagefilledrectangle($cleanCanvas, 0, 0, $width - 1, $height - 1, $transparent);

            if (! imagecopy($cleanCanvas, $sourceImage, 0, 0, 0, 0, $width, $height)) {
                throw new RuntimeException('Gagal menyalin piksel gambar PNG.');
            }

            $tempFile = tempnam(sys_get_temp_dir(), 'kaskita_png_');

            if ($tempFile === false) {
                throw new RuntimeException('Gagal membuat file sementara untuk sanitasi PNG.');
            }

            if (! @imagepng($cleanCanvas, $tempFile, 6)) {
                throw ValidationException::withMessages([
                    'proof' => 'File PNG bukti pembayaran gagal dienkode ulang.',
                ]);
            }

            $reencodedMime = (new finfo(FILEINFO_MIME_TYPE))->file($tempFile);

            if ($reencodedMime !== 'image/png' || filesize($tempFile) === false || filesize($tempFile) === 0) {
                throw ValidationException::withMessages([
                    'proof' => 'Hasil sanitasi file PNG tidak valid.',
                ]);
            }

            $stream = fopen($tempFile, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Gagal membaca file PNG hasil sanitasi.');
            }

            $written = Storage::disk('local')->put($targetPath, $stream);

            if (! $written) {
                throw new RuntimeException('Gagal menyimpan file PNG hasil sanitasi ke penyimpanan privat.');
            }

            return $targetPath;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($cleanCanvas instanceof GdImage) {
                imagedestroy($cleanCanvas);
            }

            if ($sourceImage instanceof GdImage) {
                imagedestroy($sourceImage);
            }

            unset($cleanCanvas, $sourceImage);

            if (is_string($tempFile) && $tempFile !== '' && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    private function resolveActiveMember(Request $request): Member
    {
        $member = $request->user()?->member;

        abort_unless($member !== null && $member->membership_status === 'active', 403);

        return $member;
    }

    private function isDuplicatePendingConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23000'
            && (int) $driverCode === 1062
            && str_contains($exception->getMessage(), 'payments_one_pending_per_bill_member');
    }
}
