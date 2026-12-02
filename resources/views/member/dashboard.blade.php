@extends('layouts.member')

@section('title', 'Dashboard Anggota')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Dashboard Anggota</h1>
            <p class="mt-1 text-sm text-slate-600">Selamat datang di KasKita!</p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-base font-semibold text-slate-900">Tagihan Saya</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Lihat daftar kewajiban iuran organisasi beserta status pembayaran dan riwayat pengajuan Anda.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('member.bills.index') }}"
                        class="inline-flex items-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Tagihan Saya
                    </a>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Pembayaran</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau seluruh riwayat pengajuan bukti pembayaran, hasil verifikasi, dan alasan penolakan Anda.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('member.payments.index') }}"
                        class="inline-flex items-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Riwayat Pembayaran
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection