@extends('layouts.admin')

@section('title', 'Detail Anggota')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Detail Anggota</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Informasi keanggotaan dan akun pengguna yang terhubung.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <a
                    href="{{ route('admin.members.edit', $member) }}"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Edit Anggota
                </a>
                <a
                    href="{{ route('admin.members.index') }}"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    Kembali ke Daftar Anggota
                </a>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <dl class="divide-y divide-slate-200 text-sm">
                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Nomor Anggota</dt>
                    <dd class="font-medium text-slate-900 sm:col-span-2">{{ $member->member_number }}</dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Nama</dt>
                    <dd class="text-slate-900 sm:col-span-2">{{ $member->user->name }}</dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Email</dt>
                    <dd class="text-slate-900 sm:col-span-2">{{ $member->user->email }}</dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Keanggotaan</dt>
                    <dd class="sm:col-span-2">
                        @if ($member->membership_status === 'active')
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Aktif
                            </span>
                        @else
                            <span class="inline-flex rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                Tidak Aktif
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Akun</dt>
                    <dd class="sm:col-span-2">
                        @if ($member->user->is_active)
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Aktif
                            </span>
                        @else
                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                Nonaktif
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Tanggal Bergabung</dt>
                    <dd class="text-slate-900 sm:col-span-2">{{ $member->joined_at->format('d M Y') }}</dd>
                </div>

                @if ($member->left_at)
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Tanggal Keluar</dt>
                        <dd class="text-slate-900 sm:col-span-2">{{ $member->left_at->format('d M Y') }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        @if ($member->user->role === 'member')
            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-base font-semibold text-slate-900">Kelola Status Anggota</h2>

                @if ($member->membership_status === 'active')
                    <p class="mt-1 text-sm text-slate-600">
                        Menonaktifkan anggota akan mengubah status keanggotaan menjadi tidak aktif, mencatat tanggal keluar hari ini, dan menonaktifkan akses login akun tanpa menghapus riwayat data.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('admin.members.deactivate', $member) }}"
                        class="mt-4"
                        onsubmit="return confirm('Yakin ingin menonaktifkan anggota ini? Akun anggota tidak akan bisa login sampai diaktifkan kembali.')"
                    >
                        @csrf
                        @method('PATCH')
                        <button
                            type="submit"
                            class="rounded-md bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700"
                        >
                            Nonaktifkan Anggota
                        </button>
                    </form>
                @else
                    <p class="mt-1 text-sm text-slate-600">
                        Mengaktifkan kembali anggota akan mengembalikan status keanggotaan menjadi aktif, menghapus tanggal keluar, dan membuka kembali akses login dengan password yang sudah ada.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('admin.members.activate', $member) }}"
                        class="mt-4"
                        onsubmit="return confirm('Yakin ingin mengaktifkan kembali anggota ini?')"
                    >
                        @csrf
                        @method('PATCH')
                        <button
                            type="submit"
                            class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700"
                        >
                            Aktifkan Kembali Anggota
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>
@endsection
