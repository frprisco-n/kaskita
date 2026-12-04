@use('App\Support\RupiahFormatter')

@extends('layouts.admin')

@section('title', 'Detail Pengajuan Pembayaran')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Detail Pengajuan Pembayaran</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Periksa informasi kewajiban, bukti pembayaran, dan riwayat review pengajuan anggota.
                </p>
            </div>

            <a
                href="{{ route('admin.payments.index') }}"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
            >
                Kembali ke Daftar Pembayaran
            </a>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Detail Pembayaran</h2>
            </div>

            <dl class="divide-y divide-slate-200 text-sm">
                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Pengajuan</dt>
                    <dd class="sm:col-span-2">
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
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Waktu Pengajuan</dt>
                    <dd class="text-slate-900 sm:col-span-2">
                        {{ $payment->created_at?->format('d M Y H:i') ?? '-' }}
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Nominal Pembayaran</dt>
                    <dd class="font-medium text-slate-900 sm:col-span-2">
                        {{ RupiahFormatter::format((string) $payment->amount) }}
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status Kewajiban Anggota</dt>
                    <dd class="sm:col-span-2">
                        @if ($billMember?->status === 'paid')
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Lunas
                            </span>
                        @elseif ($billMember?->status === 'cancelled')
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
                    <dt class="font-medium text-slate-600">Direview Oleh</dt>
                    <dd class="text-slate-900 sm:col-span-2">
                        {{ $payment->reviewer?->name ?? '-' }}
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Waktu Review</dt>
                    <dd class="text-slate-900 sm:col-span-2">
                        {{ $payment->reviewed_at?->format('d M Y H:i') ?? '-' }}
                    </dd>
                </div>

                @if ($payment->status === 'rejected' && $payment->rejection_reason !== null && $payment->rejection_reason !== '')
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Alasan Penolakan</dt>
                        <dd class="text-rose-800 sm:col-span-2">{{ $payment->rejection_reason }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Informasi Tagihan</h2>
                    @if ($bill)
                        <a
                            href="{{ route('admin.bills.show', $bill) }}"
                            class="text-sm font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                        >
                            Lihat Detail Tagihan
                        </a>
                    @endif
                </div>

                <dl class="divide-y divide-slate-200 text-sm">
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Judul Tagihan</dt>
                        <dd class="font-medium text-slate-900 sm:col-span-2">{{ $bill?->title ?? '-' }}</dd>
                    </div>

                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Nominal Tagihan</dt>
                        <dd class="font-medium text-slate-900 sm:col-span-2">
                            @if ($bill)
                                {{ RupiahFormatter::format((string) $bill->amount) }}
                            @else
                                -
                            @endif
                        </dd>
                    </div>

                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Tenggat Pembayaran</dt>
                        <dd class="text-slate-900 sm:col-span-2">
                            {{ $bill?->due_date?->format('d M Y') ?? '-' }}
                        </dd>
                    </div>

                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Status Tagihan</dt>
                        <dd class="sm:col-span-2">
                            @if ($bill?->status === 'published')
                                <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                    Dipublikasikan
                                </span>
                            @elseif ($bill?->status === 'cancelled')
                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                    Dibatalkan
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                    Draft
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Informasi Anggota</h2>
                    @if ($member)
                        <a
                            href="{{ route('admin.members.show', $member) }}"
                            class="text-sm font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                        >
                            Lihat Detail Anggota
                        </a>
                    @endif
                </div>

                <dl class="divide-y divide-slate-200 text-sm">
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Nama Anggota</dt>
                        <dd class="font-medium text-slate-900 sm:col-span-2">{{ $member?->user?->name ?? '-' }}</dd>
                    </div>

                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Nomor Anggota</dt>
                        <dd class="text-slate-900 sm:col-span-2">{{ $member?->member_number ?? '-' }}</dd>
                    </div>

                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Status Keanggotaan</dt>
                        <dd class="sm:col-span-2">
                            @if ($member?->membership_status === 'active')
                                <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                    Aktif
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                    Tidak Aktif
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Bukti Pembayaran</h2>
            </div>

            <div class="p-6">
                @if (! $proofExists)
                    <p class="text-sm text-rose-700">
                        File bukti pembayaran tidak ditemukan atau tidak dapat ditampilkan.
                    </p>
                @elseif ($proofKind === 'image')
                    <div class="space-y-4">
                        <div class="overflow-hidden rounded-md border border-slate-200 bg-slate-50 p-3">
                            <img
                                src="{{ route('admin.payments.proof', $payment) }}"
                                alt="Bukti pembayaran anggota"
                                class="max-h-96 w-auto rounded object-contain"
                            >
                        </div>

                        <div>
                            <a
                                href="{{ route('admin.payments.proof', $payment) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                            >
                                Buka di Tab Baru
                            </a>
                        </div>
                    </div>
                @elseif ($proofKind === 'pdf')
                    <div class="space-y-3">
                        <p class="text-sm text-slate-600">
                            Bukti pembayaran berformat PDF. Unduh file untuk memeriksanya secara manual.
                        </p>
                        <div>
                            <a
                                href="{{ route('admin.payments.proof', $payment) }}"
                                class="inline-flex items-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                            >
                                Unduh Bukti Pembayaran
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if ($payment->status === 'pending')
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="rounded-lg border border-emerald-200 bg-white p-6">
                    <h2 class="text-base font-semibold text-slate-900">Verifikasi Pembayaran</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Pastikan dana sebesar {{ RupiahFormatter::format((string) $payment->amount) }} telah benar-benar diterima organisasi.
                        Menyetujui pengajuan ini akan mengubah status pembayaran menjadi Terverifikasi dan kewajiban anggota menjadi Lunas.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('admin.payments.verify', $payment) }}"
                        class="mt-4"
                        onsubmit="if (!confirm('Yakin ingin memverifikasi pembayaran ini dan menandai kewajiban anggota sebagai lunas?')) { return false; } const btn = this.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.textContent = 'Memproses...'; }"
                    >
                        @csrf
                        @method('PATCH')
                        <button
                            type="submit"
                            class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-400"
                        >
                            Verifikasi Pembayaran
                        </button>
                    </form>
                </div>

                <div class="rounded-lg border border-rose-200 bg-white p-6">
                    <h2 class="text-base font-semibold text-slate-900">Tolak Pembayaran</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Wajib menyertakan alasan penolakan yang jelas. Kewajiban anggota tetap Belum Lunas dan anggota dapat mengirim ulang bukti pembayaran baru.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('admin.payments.reject', $payment) }}"
                        class="mt-4 space-y-4"
                        onsubmit="if (!confirm('Yakin ingin menolak pengajuan pembayaran ini?')) { return false; } const btn = this.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.textContent = 'Memproses...'; }"
                    >
                        @csrf
                        @method('PATCH')

                        <div>
                            <label for="rejection_reason" class="block text-sm font-medium text-slate-700">
                                Alasan Penolakan
                            </label>
                            <textarea
                                id="rejection_reason"
                                name="rejection_reason"
                                rows="3"
                                required
                                minlength="5"
                                maxlength="1000"
                                placeholder="Tuliskan alasan penolakan (minimal 5 karakter)..."
                                class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                            >{{ old('rejection_reason') }}</textarea>
                            @error('rejection_reason')
                                <p class="mt-1 text-sm text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <button
                                type="submit"
                                class="rounded-md bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700 disabled:cursor-not-allowed disabled:bg-slate-400"
                            >
                                Tolak Pembayaran
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Pengajuan pada Kewajiban Ini</h2>
            </div>

            @if ($historyPayments->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-slate-600">
                    Belum ada riwayat pengajuan pembayaran.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Waktu Pengajuan</th>
                                <th scope="col" class="px-6 py-3">Status</th>
                                <th scope="col" class="px-6 py-3">Reviewer</th>
                                <th scope="col" class="px-6 py-3">Waktu Review</th>
                                <th scope="col" class="px-6 py-3">Alasan Penolakan</th>
                                <th scope="col" class="px-6 py-3 text-right">Detail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($historyPayments as $historyPayment)
                                <tr class="{{ $historyPayment->id === $payment->id ? 'bg-slate-50' : 'hover:bg-slate-50' }}">
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-900">
                                        {{ $historyPayment->created_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3">
                                        @if ($historyPayment->status === 'verified')
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                Terverifikasi
                                            </span>
                                        @elseif ($historyPayment->status === 'rejected')
                                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                Ditolak
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800">
                                                Menunggu Verifikasi
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-700">
                                        {{ $historyPayment->reviewer?->name ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-600">
                                        {{ $historyPayment->reviewed_at?->format('d M Y H:i') ?? '-' }}
                                    </td>
                                    <td class="px-6 py-3 text-slate-700">
                                        @if ($historyPayment->status === 'rejected' && $historyPayment->rejection_reason !== null && $historyPayment->rejection_reason !== '')
                                            {{ $historyPayment->rejection_reason }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right">
                                        @if ($historyPayment->id === $payment->id)
                                            <span class="text-xs font-medium text-slate-500">Sedang Dilihat</span>
                                        @else
                                            <a
                                                href="{{ route('admin.payments.show', $historyPayment) }}"
                                                class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                            >
                                                Detail
                                            </a>
                                        @endif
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
