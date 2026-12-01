<?php

namespace App\Http\Requests\Admin;

use App\Models\Bill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $bill = $this->route('bill');

        return $this->user()?->role === 'admin'
            && $this->user()->is_active
            && $bill instanceof Bill
            && $bill->status === 'draft';
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('title'))) {
            $normalized['title'] = trim($this->input('title'));
        }

        if (is_string($this->input('description'))) {
            $normalized['description'] = trim($this->input('description'));
        }

        if (is_string($this->input('amount'))) {
            $normalized['amount'] = trim($this->input('amount'));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'member_ids' => ['required', 'array', 'min:1'],
            'member_ids.*' => [
                'bail',
                'required',
                'integer',
                'distinct',
                Rule::exists('members', 'id')->where('membership_status', 'active'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul tagihan wajib diisi.',
            'title.string' => 'Judul tagihan harus berupa teks.',
            'title.max' => 'Judul tagihan maksimal 100 karakter.',
            'description.string' => 'Deskripsi harus berupa teks.',
            'description.max' => 'Deskripsi maksimal 2000 karakter.',
            'amount.required' => 'Nominal tagihan wajib diisi.',
            'amount.numeric' => 'Nominal tagihan harus berupa angka.',
            'amount.gt' => 'Nominal tagihan harus lebih besar dari 0.',
            'amount.max' => 'Nominal tagihan melebihi batas maksimum.',
            'amount.decimal' => 'Nominal tagihan maksimal memiliki 2 angka di belakang koma.',
            'due_date.required' => 'Tenggat pembayaran wajib diisi.',
            'due_date.date' => 'Tenggat pembayaran harus berupa tanggal yang valid.',
            'due_date.after_or_equal' => 'Tenggat pembayaran tidak boleh sebelum hari ini.',
            'member_ids.required' => 'Pilih minimal satu anggota aktif sebagai penerima tagihan.',
            'member_ids.array' => 'Daftar penerima tagihan tidak valid.',
            'member_ids.min' => 'Pilih minimal satu anggota aktif sebagai penerima tagihan.',
            'member_ids.*.required' => 'ID anggota penerima wajib diisi.',
            'member_ids.*.integer' => 'ID anggota penerima tidak valid.',
            'member_ids.*.distinct' => 'Terdapat anggota penerima yang dipilih lebih dari satu kali.',
            'member_ids.*.exists' => 'Anggota penerima yang dipilih tidak ditemukan atau tidak aktif.',
        ];
    }
}
