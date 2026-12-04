@use('App\Support\RupiahFormatter')

@extends('layouts.admin')

@section('title', 'Daftar Tagihan')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Daftar Tagihan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau daftar tagihan iuran organisasi beserta jumlah penerima dan status kewajiban anggota.
                </p>
            </div>

            <a
                href="{{ route('admin.bills.create') }}"
                class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                Tambah Tagihan
            </a>
        </div>

        <form
            method="GET"
            action="{{ route('admin.bills.index') }}"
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

            <div class="w-full sm:w-48">
                <label for="status" class="block text-sm font-medium text-slate-700">
                    Status Tagihan
                </label>
                <select
                    id="status"
                    name="status"
                    class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                    <option value="all" @selected($status === 'all')>Semua Status</option>
                    <option value="draft" @selected($status === 'draft')>Draft</option>
                    <option value="published" @selected($status === 'published')>Dipublikasikan</option>
                    <option value="cancelled" @selected($status === 'cancelled')>Dibatalkan</option>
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
                        href="{{ route('admin.bills.index') }}"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            @if ($bills->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada data tagihan yang ditemukan.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        @if ($search !== '' || $status !== 'all')
                            Coba ubah kata kunci pencarian atau filter status tagihan.
                        @else
                            Belum ada tagihan iuran yang terdaftar.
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
                                <th scope="col" class="px-4 py-3">Tenggat</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3">Penerima</th>
                                <th scope="col" class="px-4 py-3">Kewajiban Lunas</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($bills as $bill)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-medium text-slate-900">
                                        {{ $bill->title }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-900">
                                        {{ RupiahFormatter::format((string) $bill->amount) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $bill->due_date->format('d M Y') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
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
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $bill->bill_members_count }} anggota
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $bill->paid_bill_members_count }} / {{ $bill->bill_members_count }} lunas
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-3">
                                            <a
                                                href="{{ route('admin.bills.show', $bill) }}"
                                                class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                            >
                                                Detail
                                            </a>

                                            @if ($bill->status === 'draft')
                                                <a
                                                    href="{{ route('admin.bills.edit', $bill) }}"
                                                    class="font-medium text-slate-700 underline underline-offset-4 hover:text-slate-900"
                                                >
                                                    Edit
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

        @if ($bills->hasPages())
            <div>
                {{ $bills->links() }}
            </div>
        @endif
    </div>
@endsection
