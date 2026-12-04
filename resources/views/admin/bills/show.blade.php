@use('App\Support\RupiahFormatter')

@extends('layouts.admin')

@section('title', 'Detail Tagihan')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Detail Tagihan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Informasi tagihan iuran beserta daftar kewajiban pembayaran setiap anggota.
                </p>
            </div>

            <div class="flex items-center gap-2">
                @if ($bill->status === 'draft')
                    <a
                        href="{{ route('admin.bills.edit', $bill) }}"
                        class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Edit Draft
                    </a>
                @endif

                <a
                    href="{{ route('admin.bills.index') }}"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    Kembali ke Daftar Tagihan
                </a>
            </div>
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
                    <dt class="font-medium text-slate-600">Nominal</dt>
                    <dd class="font-medium text-slate-900 sm:col-span-2">
                        {{ RupiahFormatter::format((string) $bill->amount) }}
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Tenggat Pembayaran</dt>
                    <dd class="text-slate-900 sm:col-span-2">{{ $bill->due_date->format('d M Y') }}</dd>
                </div>

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Status</dt>
                    <dd class="sm:col-span-2">
                        @if ($bill->status === 'published')
                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                Dipublikasikan
                            </span>
                        @elseif ($bill->status === 'cancelled')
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

                <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                    <dt class="font-medium text-slate-600">Dibuat Oleh</dt>
                    <dd class="text-slate-900 sm:col-span-2">{{ $bill->creator?->name ?? '-' }}</dd>
                </div>

                @if ($bill->published_at)
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Tanggal Dipublikasikan</dt>
                        <dd class="text-slate-900 sm:col-span-2">{{ $bill->published_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif

                @if ($bill->cancelled_at)
                    <div class="grid grid-cols-1 gap-1 px-6 py-4 sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-slate-600">Tanggal Dibatalkan</dt>
                        <dd class="text-slate-900 sm:col-span-2">{{ $bill->cancelled_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        @if ($bill->status === 'draft')
            @php
                $canPublish = $billMembers->isNotEmpty() && ! $hasInactiveRecipients && ! $hasPastDueDate;
            @endphp

            <div class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="text-base font-semibold text-slate-900">Publikasikan Tagihan</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Mempublikasikan tagihan akan mengunci nominal dan daftar penerima sebagai snapshot resmi. Tagihan yang sudah dipublikasikan tidak dapat diedit kembali.
                </p>

                @if (! $canPublish)
                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <p class="font-medium">Tagihan draft belum siap dipublikasikan:</p>
                        <ul class="mt-1 list-disc space-y-1 pl-5 text-xs text-amber-800">
                            @if ($billMembers->isEmpty())
                                <li>Tagihan harus memiliki minimal satu penerima. Silakan edit draft untuk menambahkan penerima aktif.</li>
                            @endif
                            @if ($hasInactiveRecipients)
                                <li>Terdapat penerima berstatus tidak aktif. Silakan edit draft terlebih dahulu untuk memperbarui daftar penerima.</li>
                            @endif
                            @if ($hasPastDueDate)
                                <li>Tenggat pembayaran sudah melewati hari ini. Silakan edit draft terlebih dahulu untuk memperbarui tenggat pembayaran.</li>
                            @endif
                        </ul>
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('admin.bills.publish', $bill) }}"
                    class="mt-4"
                    onsubmit="return confirm('Yakin ingin mempublikasikan tagihan ini? Setelah dipublikasikan, nominal dan daftar penerima tidak dapat diubah lagi.')"
                >
                    @csrf
                    @method('PATCH')
                    <button
                        type="submit"
                        @disabled(! $canPublish)
                        class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-400"
                    >
                        Publikasikan Tagihan
                    </button>
                </form>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Total Kewajiban</p>
                <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $summary['total'] }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Lunas</p>
                <p class="mt-1 text-2xl font-semibold text-emerald-700">{{ $summary['paid'] }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Belum Lunas</p>
                <p class="mt-1 text-2xl font-semibold text-amber-700">{{ $summary['unpaid'] }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Dibatalkan</p>
                <p class="mt-1 text-2xl font-semibold text-rose-700">{{ $summary['cancelled'] }}</p>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Daftar Penerima Tagihan</h2>
            </div>

            @if ($billMembers->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Belum ada penerima pada tagihan ini.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Daftar kewajiban anggota akan tampil setelah penerima ditetapkan pada tagihan.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3">Nomor Anggota</th>
                                <th scope="col" class="px-6 py-3">Nama Anggota</th>
                                <th scope="col" class="px-6 py-3">Status Kewajiban</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($billMembers as $billMember)
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-6 py-3 font-medium text-slate-900">
                                        {{ $billMember->member?->member_number ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-900">
                                        {{ $billMember->member?->user?->name ?? '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3">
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
