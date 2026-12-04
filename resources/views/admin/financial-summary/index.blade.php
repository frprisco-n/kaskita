@use('App\Support\RupiahFormatter')

@extends('layouts.admin')

@section('title', 'Ringkasan Keuangan')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Ringkasan Keuangan</h1>
            <p class="mt-1 text-sm text-slate-600">
                Ringkasan pemasukan organisasi berdasarkan pembayaran yang telah diverifikasi serta progres kewajiban per tagihan terbit.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="flex flex-col items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Total Target Tagihan Terbit</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">
                    {{ RupiahFormatter::format($summary['total_target_amount']) }}
                </p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $summary['paid_obligations_count'] + $summary['unpaid_obligations_count'] }} kewajiban aktif pada tagihan dipublikasikan
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-emerald-200 bg-white p-6 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Total Pemasukan Terverifikasi</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-700">
                    {{ RupiahFormatter::format($summary['total_verified_income']) }}
                </p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $summary['verified_payments_count'] }} pembayaran berstatus terverifikasi
                </p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-lg border border-amber-200 bg-white p-6 text-center">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-600">Total Kewajiban Belum Dibayar</p>
                <p class="mt-2 text-2xl font-semibold text-amber-700">
                    {{ RupiahFormatter::format($summary['total_unpaid_amount']) }}
                </p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $summary['unpaid_obligations_count'] }} kewajiban belum lunas pada tagihan terbit
                </p>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Ringkasan Per Tagihan Terbit</h2>
                <p class="mt-0.5 text-xs text-slate-600">
                    Hanya menampilkan tagihan berstatus dipublikasikan. Pengajuan menunggu verifikasi dan ditolak tidak dihitung sebagai pemasukan.
                </p>
            </div>

            @if ($bills->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Belum ada tagihan yang dipublikasikan.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        Ringkasan pemasukan per tagihan akan tampil setelah tagihan dipublikasikan.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-4 py-3">Judul Tagihan</th>
                                <th scope="col" class="px-4 py-3">Jatuh Tempo</th>
                                <th scope="col" class="px-4 py-3 text-right">Penerima</th>
                                <th scope="col" class="px-4 py-3 text-right">Lunas</th>
                                <th scope="col" class="px-4 py-3 text-right">Belum Lunas</th>
                                <th scope="col" class="px-4 py-3 text-right">Target Tagihan</th>
                                <th scope="col" class="px-4 py-3 text-right">Pemasukan Terverifikasi</th>
                                <th scope="col" class="px-4 py-3 text-right">Sisa Kewajiban</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($bills as $bill)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-medium text-slate-900">
                                        <a
                                            href="{{ route('admin.bills.show', $bill) }}"
                                            class="underline underline-offset-4 hover:text-slate-700"
                                        >
                                            {{ $bill->title }}
                                        </a>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $bill->due_date->format('d M Y') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-900">
                                        {{ (int) $bill->recipients_count }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-emerald-700">
                                        {{ (int) $bill->paid_count }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-amber-700">
                                        {{ (int) $bill->unpaid_count }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-900">
                                        {{ RupiahFormatter::format((string) $bill->target_amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-emerald-700">
                                        {{ RupiahFormatter::format((string) $bill->verified_income) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-amber-700">
                                        {{ RupiahFormatter::format((string) $bill->unpaid_amount) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($bills->hasPages())
            <div>
                {{ $bills->links() }}
            </div>
        @endif
    </div>
@endsection
