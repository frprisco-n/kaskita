@extends('layouts.admin')

@section('title', 'Edit Anggota')

@section('content')
    @php
        $maxJoinedAt = $member->left_at && $member->left_at->isBefore(today())
            ? $member->left_at->toDateString()
            : now()->toDateString();
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Edit Anggota</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Perbarui informasi akun dan data keanggotaan untuk {{ $member->user->name }}.
                </p>
            </div>

            <a
                href="{{ route('admin.members.show', $member) }}"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
            >
                Kembali ke Detail Anggota
            </a>
        </div>

        <form
            method="POST"
            action="{{ route('admin.members.update', $member) }}"
            class="space-y-5 rounded-lg border border-slate-200 bg-white p-6"
        >
            @csrf
            @method('PUT')

            <div>
                <label for="name" class="block text-sm font-medium text-slate-700">
                    Nama Lengkap
                </label>
                <input
                    id="name"
                    type="text"
                    name="name"
                    value="{{ old('name', $member->user->name) }}"
                    required
                    autofocus
                    maxlength="255"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                @error('name')
                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700">
                    Email
                </label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email', $member->user->email) }}"
                    required
                    maxlength="255"
                    autocomplete="email"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                @error('email')
                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="member_number" class="block text-sm font-medium text-slate-700">
                        Nomor Anggota
                    </label>
                    <input
                        id="member_number"
                        type="text"
                        name="member_number"
                        value="{{ old('member_number', $member->member_number) }}"
                        required
                        maxlength="30"
                        placeholder="Contoh: MBR-001"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                    >
                    @error('member_number')
                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="joined_at" class="block text-sm font-medium text-slate-700">
                        Tanggal Bergabung
                    </label>
                    <input
                        id="joined_at"
                        type="date"
                        name="joined_at"
                        value="{{ old('joined_at', $member->joined_at->toDateString()) }}"
                        max="{{ $maxJoinedAt }}"
                        required
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                    >
                    @error('joined_at')
                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="space-y-4 border-t border-slate-200 pt-5">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Ubah Password (Opsional)</h2>
                    <p class="mt-1 text-xs text-slate-600">
                        Kosongkan kedua kolom password jika tidak ingin mengubah password anggota.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">
                            Password Baru
                        </label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            autocomplete="new-password"
                            data-min-length="8"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                        >
                        @error('password')
                            <p
                                id="password-server-error"
                                data-error-type="{{ $message === 'Konfirmasi password tidak cocok.' ? 'confirmation' : 'password' }}"
                                class="mt-1 text-sm text-rose-600"
                            >{{ $message }}</p>
                        @enderror
                        <p
                            id="password-length-error"
                            class="mt-1 hidden text-sm text-rose-600"
                            aria-live="polite"
                        ></p>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">
                            Konfirmasi Password Baru
                        </label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                        >
                        <p
                            id="password-confirmation-error"
                            class="mt-1 hidden text-sm text-rose-600"
                            aria-live="polite"
                        ></p>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                <a
                    href="{{ route('admin.members.show', $member) }}"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    <script>
        (() => {
            const passwordInput = document.getElementById('password');
            const confirmationInput = document.getElementById('password_confirmation');
            const lengthError = document.getElementById('password-length-error');
            const confirmationError = document.getElementById('password-confirmation-error');
            const serverError = document.getElementById('password-server-error');

            if (!passwordInput || !confirmationInput || !lengthError || !confirmationError) {
                return;
            }

            const minLength = Number(passwordInput.dataset.minLength) || 8;
            let passwordTouched = false;
            let confirmationTouched = false;

            const setFieldError = (input, errorElement, message) => {
                if (message) {
                    errorElement.textContent = message;
                    errorElement.classList.remove('hidden');
                    input.setAttribute('aria-invalid', 'true');
                    input.classList.remove('border-slate-300');
                    input.classList.add('border-rose-500');
                } else {
                    errorElement.textContent = '';
                    errorElement.classList.add('hidden');
                    input.removeAttribute('aria-invalid');
                    input.classList.remove('border-rose-500');
                    input.classList.add('border-slate-300');
                }
            };

            const clearServerError = (source) => {
                if (!serverError) {
                    return;
                }

                const errorType = serverError.dataset.errorType;

                if (source === 'password' || errorType === 'confirmation') {
                    serverError.classList.add('hidden');
                }
            };

            const validatePasswordLength = () => {
                if (!passwordTouched) {
                    return;
                }

                const value = passwordInput.value;

                if (value.length > 0 && value.length < minLength) {
                    setFieldError(passwordInput, lengthError, `Password minimal ${minLength} karakter.`);
                } else {
                    setFieldError(passwordInput, lengthError, '');
                }
            };

            const validatePasswordConfirmation = () => {
                const confirmValue = confirmationInput.value;

                if (!confirmationTouched && confirmValue.length === 0) {
                    return;
                }

                if (confirmValue !== passwordInput.value) {
                    setFieldError(confirmationInput, confirmationError, 'Konfirmasi password tidak cocok.');
                } else {
                    setFieldError(confirmationInput, confirmationError, '');
                }
            };

            passwordInput.addEventListener('input', () => {
                passwordTouched = true;
                clearServerError('password');
                validatePasswordLength();
                validatePasswordConfirmation();
            });

            confirmationInput.addEventListener('input', () => {
                confirmationTouched = true;
                clearServerError('confirmation');
                validatePasswordConfirmation();
            });
        })();
    </script>
@endsection
