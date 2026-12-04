@use('App\Support\RupiahFormatter')

@extends('layouts.member')

@section('title', 'Detail Tagihan')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Detail Tagihan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Informasi kewajiban iuran Anda beserta riwayat pengajuan pembayaran.
                </p>
            </div>

            <a
                href="{{ route('member.bills.index') }}"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
            >
                Kembali ke Tagihan Saya
            </a>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <dl class="divide-y divide-slate-200 text-sm">
                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Judul Tagihan</dt>
                    <dd class="font-medium text-slate-900 sm:col-span-2">{{ $bill->title }}</dd>
                </div>

                @if ($bill->description !== null && $bill->description !== '')
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Deskripsi</dt>
                        <dd class="text-slate-900 sm:col-span-2">{{ $bill->description }}</dd>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Nominal Tagihan</dt>
                    <dd class="font-medium text-slate-900 sm:col-span-2">
                        {{ RupiahFormatter::format((string) $bill->amount) }}
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Tenggat Pembayaran</dt>
                    <dd class="text-slate-900 sm:col-span-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span>{{ $bill->due_date->format('d M Y') }}</span>
                            @if ($isOverdue)
                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                    Lewat Tenggat
                                </span>
                            @endif
                        </div>
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Kewajiban</dt>
                    <dd class="sm:col-span-2">
                        @if ($billMember->status === 'paid')
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Lunas
                            </span>
                        @elseif ($billMember->status === 'cancelled')
                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                Dibatalkan
                            </span>
                        @else
                            <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                                Belum Lunas
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Pengajuan Terbaru</dt>
                    <dd class="sm:col-span-2">
                        @if ($latestPayment === null)
                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                Belum Ada Pengajuan
                            </span>
                        @elseif ($latestPayment->status === 'pending')
                            <span class="inline-flex rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800">
                                Menunggu Verifikasi
                            </span>
                        @elseif ($latestPayment->status === 'verified')
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Terverifikasi
                            </span>
                        @else
                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                Ditolak
                            </span>
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        @if ($canSubmitPayment)
            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-base font-semibold text-slate-900">
                    {{ $latestPayment?->status === 'rejected' ? 'Kirim Ulang Bukti Pembayaran' : 'Kirim Bukti Pembayaran' }}
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    Unggah bukti pembayaran sebesar {{ RupiahFormatter::format((string) $bill->amount) }}.
                    Pengajuan akan berstatus menunggu verifikasi hingga diperiksa secara manual oleh administrator.
                </p>

                @if ($latestPayment?->status === 'rejected')
                    <div class="mt-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                        <p class="font-medium">Pengajuan sebelumnya ditolak oleh administrator.</p>
                        @if ($latestPayment->rejection_reason !== null && $latestPayment->rejection_reason !== '')
                            <p class="mt-1 text-rose-800">
                                Alasan penolakan: {{ $latestPayment->rejection_reason }}
                            </p>
                        @endif
                        <p class="mt-1 text-xs text-rose-800">
                            Silakan kirim bukti pembayaran baru di bawah ini. Riwayat pengajuan sebelumnya tetap tersimpan.
                        </p>
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('member.bills.payments.store', $billMember) }}"
                    enctype="multipart/form-data"
                    class="mt-4 space-y-4"
                    onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.textContent = 'Mengirim...'; }"
                >
                    @csrf

                    <div>
                        <label for="proof" class="block text-sm font-medium text-slate-700">
                            File Bukti Pembayaran
                        </label>
                        <input
                            id="proof"
                            name="proof"
                            type="file"
                            accept=".jpg,.jpeg,.png,.pdf"
                            required
                            class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 file:mr-4 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-slate-800 focus:border-slate-500 focus:outline-none"
                        >
                        <p class="mt-1 text-xs text-slate-600">
                            Format yang diterima: JPG, JPEG, PNG, atau PDF. Ukuran maksimal 10 MB per file.
                        </p>
                        @error('proof')
                            <p class="mt-1 text-sm text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <button
                            type="submit"
                            class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-400"
                        >
                            {{ $latestPayment?->status === 'rejected' ? 'Kirim Ulang Bukti Pembayaran' : 'Kirim Bukti Pembayaran' }}
                        </button>
                    </div>
                </form>
            </div>
        @elseif ($hasPendingPayment)
            <div class="rounded-lg border border-sky-200 bg-sky-50 p-6 text-sm text-sky-900">
                <h2 class="text-base font-semibold text-sky-900">Pengajuan Sedang Menunggu Verifikasi</h2>
                <p class="mt-1 text-sky-800">
                    Bukti pembayaran Anda telah diterima dan sedang menunggu verifikasi manual oleh administrator.
                    Status kewajiban akan diperbarui menjadi lunas setelah pembayaran disetujui.
                </p>
            </div>
        @endif

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Pengajuan Pembayaran</h2>
            </div>

            @if ($payments->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Belum ada pengajuan pembayaran.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Riwayat pengajuan pembayaran Anda untuk tagihan ini akan tampil di sini.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Waktu Pengajuan</th>
                                <th scope="col" class="px-6 py-3">Nominal</th>
                                <th scope="col" class="px-6 py-3">Status</th>
                                <th scope="col" class="px-6 py-3">Waktu Verifikasi</th>
                                <th scope="col" class="px-6 py-3">Alasan Penolakan</th>
                                <th scope="col" class="px-6 py-3 text-right">Bukti</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($payments as $payment)
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-900">
                                        {{ $payment->created_at?->format('d M Y H:i') ?? '-' }}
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
                                    <td class="px-6 py-3 text-slate-700">
                                        @if ($payment->status === 'rejected' && $payment->rejection_reason !== null && $payment->rejection_reason !== '')
                                            {{ $payment->rejection_reason }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right">
                                        <a
                                            href="{{ route('member.payments.proof', $payment) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                        >
                                            Lihat Bukti
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
