<?php

namespace App\Http\Requests\Member;

use App\Models\BillMember;
use Closure;
use finfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StorePaymentRequest extends FormRequest
{
    private const int MAX_PNG_WIDTH = 6000;

    private const int MAX_PNG_HEIGHT = 6000;

    private const int MAX_PNG_TOTAL_PIXELS = 12_000_000;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || $user->role !== 'member' || ! $user->is_active) {
            return false;
        }

        $member = $user->member;

        if ($member === null || $member->membership_status !== 'active') {
            return false;
        }

        $billMember = $this->route('billMember');

        if (! $billMember instanceof BillMember || $billMember->member_id !== $member->id) {
            return false;
        }

        $bill = $billMember->bill;

        if ($bill === null || $bill->status !== 'published') {
            abort(404);
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'proof' => [
                'bail',
                'required',
                'file',
                'extensions:jpg,jpeg,png,pdf',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:10240',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        $fail('Bukti pembayaran harus berupa file yang valid.');

                        return;
                    }

                    $realPath = $value->getRealPath();

                    if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
                        $fail('Bukti pembayaran harus berupa file yang valid.');

                        return;
                    }

                    $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($realPath);

                    if (! in_array($detectedMime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                        $fail('Isi file bukti pembayaran tidak valid. Gunakan file JPG, PNG, atau PDF asli.');

                        return;
                    }

                    if ($detectedMime === 'image/png') {
                        $this->validatePngContent($realPath, $fail);
                    }
                },
            ],
        ];
    }

    private function validatePngContent(string $realPath, Closure $fail): void
    {
        if (! function_exists('imagecreatefrompng') || ! function_exists('imagepng')) {
            $fail('Pemrosesan gambar PNG tidak tersedia di server.');

            return;
        }

        $imageInfo = @getimagesize($realPath);

        if ($imageInfo === false || ($imageInfo[2] ?? null) !== IMAGETYPE_PNG) {
            $fail('File PNG bukti pembayaran rusak atau tidak valid.');

            return;
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);

        if ($width <= 0 || $height <= 0) {
            $fail('Dimensi gambar PNG tidak valid.');

            return;
        }

        if ($width > self::MAX_PNG_WIDTH || $height > self::MAX_PNG_HEIGHT) {
            $fail('Dimensi gambar PNG maksimal 6.000 x 6.000 piksel.');

            return;
        }

        if (($width * $height) > self::MAX_PNG_TOTAL_PIXELS) {
            $fail('Total resolusi gambar PNG maksimal 12 megapiksel.');

            return;
        }

        $decoded = @imagecreatefrompng($realPath);

        if ($decoded === false) {
            $fail('File PNG bukti pembayaran rusak atau tidak dapat diproses.');

            return;
        }

        imagedestroy($decoded);
        unset($decoded);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proof.required' => 'Bukti pembayaran wajib diunggah.',
            'proof.file' => 'Bukti pembayaran harus berupa file yang valid.',
            'proof.extensions' => 'Format file bukti pembayaran harus JPG, JPEG, PNG, atau PDF.',
            'proof.mimes' => 'Format file bukti pembayaran harus JPG, JPEG, PNG, atau PDF.',
            'proof.mimetypes' => 'Tipe file bukti pembayaran tidak valid. Gunakan file JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran file bukti pembayaran maksimal 10 MB.',
        ];
    }
}
