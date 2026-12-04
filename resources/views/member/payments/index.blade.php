@use('App\Support\RupiahFormatter')

@extends('layouts.member')

@section('title', 'Riwayat Pembayaran')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Riwayat Pembayaran</h1>
            <p class="mt-1 text-sm text-slate-600">
                Daftar seluruh pengajuan bukti pembayaran Anda beserta status verifikasi dan alasan penolakan.
            </p>
        </div>

        <form
            method="GET"
            action="{{ route('member.payments.index') }}"
            class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:flex-row sm:items-end"
        >
            <div class="flex-1">
                <label for="search" class="block text-sm font-medium text-slate-700">
                    Cari Tagihan
                </label>
                <input
                    id="search"
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Cari judul tagihan..."
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                >
            </div>

            <div class="w-full sm:w-56">
                <label for="status" class="block text-sm font-medium text-slate-700">
                    Status Pengajuan
                </label>
                <select
                    id="status"
                    name="status"
                    class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                    <option value="all" @selected($status === 'all')>Semua Status</option>
                    <option value="pending" @selected($status === 'pending')>Menunggu Verifikasi</option>
                    <option value="verified" @selected($status === 'verified')>Terverifikasi</option>
                    <option value="rejected" @selected($status === 'rejected')>Ditolak</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="submit"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Terapkan
                </button>

                @if ($search !== '' || $status !== 'all')
                    <a
                        href="{{ route('member.payments.index') }}"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            @if ($payments->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada riwayat pembayaran yang ditemukan.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        @if ($search !== '' || $status !== 'all')
                            Coba ubah kata kunci pencarian atau filter status pengajuan pembayaran.
                        @else
                            Anda belum memiliki riwayat pengajuan pembayaran.
                        @endif
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-4 py-3">Waktu Pengajuan</th>
                                <th scope="col" class="px-4 py-3">Tagihan</th>
                                <th scope="col" class="px-4 py-3">Nominal</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3">Waktu Verifikasi</th>
                                <th scope="col" class="px-4 py-3">Alasan Penolakan</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($payments as $payment)
                                @php
                                    $bill = $payment->billMember?->bill;
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-900">
                                        {{ $payment->created_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-slate-900">
                                            {{ $bill?->title ?? '-' }}
                                        </div>
                                        @if ($bill?->due_date)
                                            <div class="text-xs text-slate-600">
                                                Tenggat: {{ $bill->due_date->format('d M Y') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                        {{ RupiahFormatter::format((string) $payment->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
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
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $payment->reviewed_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-slate-700">
                                        @if ($payment->status === 'rejected' && $payment->rejection_reason !== null && $payment->rejection_reason !== '')
                                            {{ $payment->rejection_reason }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-3">
                                            <a
                                                href="{{ route('member.payments.proof', $payment) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                            >
                                                Lihat Bukti
                                            </a>
                                            @if ($payment->billMember)
                                                <a
                                                    href="{{ route('member.bills.show', $payment->billMember) }}"
                                                    class="font-medium text-slate-700 underline underline-offset-4 hover:text-slate-900"
                                                >
                                                    Detail Tagihan
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($payments->hasPages())
            <div>
                {{ $payments->links() }}
            </div>
        @endif
    </div>
@endsection
