<?php

namespace App\Http\Requests\Admin;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin' && $this->user()->is_active;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = Str::lower(trim($this->input('email')));
        }

        if (is_string($this->input('member_number'))) {
            $normalized['member_number'] = trim($this->input('member_number'));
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
        /** @var Member $member */
        $member = $this->route('member');

        $joinedAtRules = ['required', 'date', 'before_or_equal:today'];

        if ($member->left_at !== null) {
            $joinedAtRules[] = 'before_or_equal:'.$member->left_at->toDateString();
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($member->user_id),
            ],
            'member_number' => [
                'required',
                'string',
                'max:30',
                Rule::unique('members', 'member_number')->ignore($member->id),
            ],
            'joined_at' => $joinedAtRules,
            'password' => ['nullable', 'required_with:password_confirmation', 'string', Password::default(), 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        /** @var Member $member */
        $member = $this->route('member');

        return [
            'name.required' => 'Nama wajib diisi.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Email harus berupa teks.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 255 karakter.',
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'member_number.required' => 'Nomor anggota wajib diisi.',
            'member_number.string' => 'Nomor anggota harus berupa teks.',
            'member_number.max' => 'Nomor anggota maksimal 30 karakter.',
            'member_number.unique' => 'Nomor anggota sudah terdaftar.',
            'joined_at.required' => 'Tanggal bergabung wajib diisi.',
            'joined_at.date' => 'Tanggal bergabung harus berupa tanggal yang valid.',
            'joined_at.before_or_equal' => $member->left_at !== null
                ? 'Tanggal bergabung tidak boleh melebihi tanggal keluar atau hari ini.'
                : 'Tanggal bergabung tidak boleh melebihi hari ini.',
            'password.required_with' => 'Password baru wajib diisi jika konfirmasi password diisi.',
            'password.string' => 'Password harus berupa teks.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }
}
