@use('App\Support\RupiahFormatter')

@extends('layouts.member')

@section('title', 'Dashboard Anggota')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Dashboard Anggota</h1>
            <p class="mt-1 text-sm text-slate-600">
                Ringkasan kewajiban tagihan, tenggat pembayaran, dan aktivitas pengajuan pembayaran pribadi Anda.
            </p>
        </div>

        @if ($memberProfileStatus === 'missing')
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                <p class="font-medium">Data keanggotaan belum tersedia.</p>
                <p class="mt-1 text-amber-800">
                    Akun Anda belum terhubung dengan profil keanggotaan aktif. Silakan hubungi administrator untuk melengkapi data keanggotaan Anda.
                </p>
            </div>
        @elseif ($memberProfileStatus === 'inactive')
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                <p class="font-medium">Status keanggotaan tidak aktif.</p>
                <p class="mt-1 text-amber-800">
                    Profil keanggotaan Anda saat ini berstatus tidak aktif sehingga ringkasan tagihan dan pembayaran tidak ditampilkan. Silakan hubungi administrator apabila diperlukan.
                </p>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="flex flex-col items-center justify-center rounded-lg border border-amber-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Belum Dibayar</p>
                <p class="mt-2 text-2xl font-semibold text-amber-700">{{ $summary['unpaid_obligations_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    Total {{ RupiahFormatter::format($summary['unpaid_obligations_amount']) }}
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-rose-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Terlambat</p>
                <p class="mt-2 text-2xl font-semibold text-rose-700">{{ $summary['overdue_obligations_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">Melewati jatuh tempo</p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-amber-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Segera Jatuh Tempo</p>
                <p class="mt-2 text-2xl font-semibold text-amber-700">{{ $summary['due_soon_obligations_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">Dalam 7 hari ke depan</p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-sky-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Menunggu Verifikasi</p>
                <p class="mt-2 text-2xl font-semibold text-sky-700">{{ $summary['pending_payments_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">Menunggu pemeriksaan admin</p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-emerald-200 bg-white p-5 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Sudah Lunas</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-700">{{ $summary['paid_obligations_count'] }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    Terverifikasi {{ RupiahFormatter::format($summary['verified_paid_amount']) }}
                </p>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Tagihan Prioritas</h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Maksimal 5 tagihan belum dibayar yang diurutkan dari jatuh tempo paling awal.
                    </p>
                </div>

                <a
                    href="{{ route('member.bills.index') }}"
                    class="text-sm font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                >
                    Lihat Semua Tagihan
                </a>
            </div>

            @if ($priorityBills->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada tagihan yang perlu dibayar saat ini.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Seluruh kewajiban tagihan aktif Anda sudah lunas atau belum ada tagihan baru.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Judul Tagihan</th>
                                <th scope="col" class="px-6 py-3">Jatuh Tempo</th>
                                <th scope="col" class="px-6 py-3">Nominal</th>
                                <th scope="col" class="px-6 py-3">Status Pengajuan</th>
                                <th scope="col" class="px-6 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($priorityBills as $billMember)
                                @php
                                    $bill = $billMember->bill;
                                    $latestPayment = $billMember->latestPayment;
                                    $isOverdue = $bill->due_date->lt($today);
                                    $isDueSoon = ! $isOverdue && $bill->due_date->lte($dueSoonLimit);
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-6 py-3 font-medium text-slate-900">
                                        {{ $bill->title }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-600">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span>{{ $bill->due_date->format('d M Y') }}</span>
                                            @if ($isOverdue)
                                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                    Terlambat
                                                </span>
                                            @elseif ($isDueSoon)
                                                <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                                                    Segera Jatuh Tempo
                                                </span>
                                            @else
                                                <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                    Jatuh Tempo Mendatang
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 font-medium text-slate-900">
                                        {{ RupiahFormatter::format((string) $bill->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3">
                                        @if ($latestPayment === null)
                                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                Belum Mengirim Pembayaran
                                            </span>
                                        @elseif ($latestPayment->status === 'pending')
                                            <span class="inline-flex rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800">
                                                Menunggu Verifikasi
                                            </span>
                                        @elseif ($latestPayment->status === 'rejected')
                                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                Ditolak
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                Terverifikasi
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right">
                                        <a
                                            href="{{ route('member.bills.show', $billMember) }}"
                                            class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                        >
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Aktivitas Pembayaran Terbaru</h2>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Maksimal 5 pengajuan pembayaran terbaru Anda beserta status verifikasinya.
                    </p>
                </div>

                <a
                    href="{{ route('member.payments.index') }}"
                    class="text-sm font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                >
                    Lihat Semua Riwayat
                </a>
            </div>

            @if ($recentPayments->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Belum ada aktivitas pengajuan pembayaran.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Pengajuan bukti pembayaran yang Anda kirimkan akan tampil di sini.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Waktu Pengajuan</th>
                                <th scope="col" class="px-6 py-3">Tagihan</th>
                                <th scope="col" class="px-6 py-3">Nominal</th>
                                <th scope="col" class="px-6 py-3">Status</th>
                                <th scope="col" class="px-6 py-3">Waktu Review</th>
                                <th scope="col" class="px-6 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($recentPayments as $payment)
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-900">
                                        {{ $payment->created_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="px-6 py-3 font-medium text-slate-900">
                                        {{ $payment->billMember?->bill?->title ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 font-medium text-slate-900">
                                        {{ RupiahFormatter::format((string) $payment->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3">
                                        @if ($payment->status === 'verified')
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                Terverifikasi
                                            </span>
                                        @elseif ($payment->status === 'rejected')
                                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                Ditolak
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800">
                                                Menunggu Verifikasi
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-600">
                                        {{ $payment->reviewed_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right">
                                        @if ($payment->billMember)
                                            <a
                                                href="{{ route('member.bills.show', $payment->billMember) }}"
                                                class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                            >
                                                Detail Tagihan
                                            </a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Tagihan Saya</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Lihat daftar kewajiban iuran organisasi beserta status pembayaran dan riwayat pengajuan Anda.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('member.bills.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Tagihan Saya
                    </a>
                </div>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Pembayaran</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau seluruh riwayat pengajuan bukti pembayaran, hasil verifikasi, dan alasan penolakan Anda.
                </p>
                <div class="mt-4">
                    <a
                        href="{{ route('member.payments.index') }}"
                        class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Lihat Riwayat Pembayaran
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection