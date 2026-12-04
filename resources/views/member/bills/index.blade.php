@use('App\Support\RupiahFormatter')

@extends('layouts.member')

@section('title', 'Tagihan Saya')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Tagihan Saya</h1>
            <p class="mt-1 text-sm text-slate-600">
                Daftar kewajiban iuran organisasi Anda beserta status pembayaran dan pengajuan terbaru.
            </p>
        </div>

        <form
            method="GET"
            action="{{ route('member.bills.index') }}"
            class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:flex-row sm:items-end"
        >
            <div class="w-full sm:w-56">
                <label for="status" class="block text-sm font-medium text-slate-700">
                    Status Kewajiban
                </label>
                <select
                    id="status"
                    name="status"
                    class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                    <option value="all" @selected($status === 'all')>Semua</option>
                    <option value="unpaid" @selected($status === 'unpaid')>Belum Lunas</option>
                    <option value="paid" @selected($status === 'paid')>Lunas</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="submit"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Terapkan
                </button>

                @if ($status !== 'all')
                    <a
                        href="{{ route('member.bills.index') }}"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            @if ($billMembers->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada tagihan yang ditemukan.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        @if ($status !== 'all')
                            Coba ubah filter status kewajiban untuk melihat tagihan lainnya.
                        @else
                            Saat ini Anda belum memiliki kewajiban tagihan yang dipublikasikan.
                        @endif
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-4 py-3">Judul Tagihan</th>
                                <th scope="col" class="px-4 py-3">Nominal</th>
                                <th scope="col" class="px-4 py-3">Tenggat Pembayaran</th>
                                <th scope="col" class="px-4 py-3">Status Kewajiban</th>
                                <th scope="col" class="px-4 py-3">Pengajuan Terbaru</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($billMembers as $billMember)
                                @php
                                    $bill = $billMember->bill;
                                    $latestPayment = $billMember->latestPayment;
                                    $isOverdue = $billMember->status === 'unpaid' && $bill->due_date->isBefore(today());
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-medium text-slate-900">
                                        {{ $bill->title }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-900">
                                        {{ RupiahFormatter::format((string) $bill->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span>{{ $bill->due_date->format('d M Y') }}</span>
                                            @if ($isOverdue)
                                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                    Lewat Tenggat
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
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
                                    <td class="whitespace-nowrap px-4 py-3">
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
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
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

        @if ($billMembers->hasPages())
            <div>
                {{ $billMembers->links() }}
            </div>
        @endif
    </div>
@endsection
