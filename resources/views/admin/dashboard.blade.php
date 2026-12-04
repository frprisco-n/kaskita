@use('App\Support\RupiahFormatter')

@extends('layouts.admin')

@section('title', 'Dashboard Admin')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Dashboard Admin</h1>
            <p class="mt-1 text-sm text-slate-600">
                Ringkasan pengelolaan anggota, tagihan aktif, kewajiban pembayaran, dan pemasukan terverifikasi KasKita.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Anggota Aktif</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $summary['active_members_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    dari {{ $summary['total_members_count'] }} total anggota
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Tagihan Aktif</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $summary['active_bills_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">Tagihan berstatus dipublikasikan</p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Kewajiban Belum Dibayar</p>
                <p class="mt-2 text-2xl font-semibold text-amber-700">{{ $summary['unpaid_obligations_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    Total {{ RupiahFormatter::format($summary['unpaid_obligations_amount']) }}
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Menunggu Verifikasi</p>
                <p class="mt-2 text-2xl font-semibold text-sky-700">{{ $summary['pending_payments_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    <a
                        href="{{ route('admin.payments.index') }}"
                        class="font-medium text-slate-700 underline underline-offset-4 hover:text-slate-900"
                    >
                        Buka antrean review
                    </a>
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-emerald-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Pemasukan Terverifikasi</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-700">
                    {{ RupiahFormatter::format($summary['verified_income_amount']) }}
                </p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $summary['verified_payments_count'] }} transaksi terverifikasi
                </p>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Antrean Verifikasi Terbaru</h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Maksimal 5 pengajuan pembayaran terbaru yang menunggu verifikasi manual.
                    </p>
                </div>

                <a
                    href="{{ route('admin.payments.index') }}"
                    class="text-sm font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                >
                    Lihat Semua Pengajuan
                </a>
            </div>

            @if ($recentPendingPayments->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada pembayaran yang menunggu verifikasi.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Pengajuan bukti pembayaran baru dari anggota akan tampil di sini.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Waktu Pengajuan</th>
                                <th scope="col" class="px-6 py-3">Anggota</th>
                                <th scope="col" class="px-6 py-3">Tagihan</th>
                                <th scope="col" class="px-6 py-3">Nominal</th>
                                <th scope="col" class="px-6 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($recentPendingPayments as $payment)
                                @php
                                    $member = $payment->billMember?->member;
                                    $bill = $payment->billMember?->bill;
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-900">
                                        {{ $payment->created_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="px-6 py-3">
                                        <div class="font-medium text-slate-900">{{ $member?->user?->name ?? '-' }}</div>
                                        <div class="text-xs text-slate-600">{{ $member?->member_number ?? '-' }}</div>
                                    </td>
                                    <td class="px-6 py-3 text-slate-900">
                                        {{ $bill?->title ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 font-medium text-slate-900">
                                        {{ RupiahFormatter::format((string) $payment->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right">
                                        <a
                                            href="{{ route('admin.payments.show', $payment) }}"
                                            class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                        >
                                            Periksa
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Manajemen Anggota</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Lihat daftar anggota organisasi beserta status keanggotaan dan akun mereka.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('admin.members.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Daftar Anggota
                    </a>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Manajemen Tagihan</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau daftar tagihan iuran organisasi beserta kewajiban pembayaran setiap anggota.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('admin.bills.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Daftar Tagihan
                    </a>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Verifikasi Pembayaran</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Periksa bukti pembayaran anggota yang masuk lalu verifikasi atau tolak secara manual.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('admin.payments.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Pengajuan Pembayaran
                    </a>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Ringkasan Keuangan</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau total target tagihan terbit, pemasukan terverifikasi, dan sisa kewajiban per tagihan.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('admin.financial-summary.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Ringkasan Keuangan
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection
