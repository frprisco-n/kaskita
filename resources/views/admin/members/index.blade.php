@extends('layouts.admin')

@section('title', 'Daftar Anggota')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Daftar Anggota</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau daftar anggota organisasi beserta status keanggotaan dan akun mereka.
                </p>
            </div>

            <a
                href="{{ route('admin.members.create') }}"
                class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                Tambah Anggota
            </a>
        </div>

        <form
            method="GET"
            action="{{ route('admin.members.index') }}"
            class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:flex-row sm:items-end"
        >
            <div class="flex-1">
                <label for="search" class="block text-sm font-medium text-slate-700">
                    Cari Anggota
                </label>
                <input
                    id="search"
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Cari nama, email, atau nomor anggota..."
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                >
            </div>

            <div class="w-full sm:w-48">
                <label for="status" class="block text-sm font-medium text-slate-700">
                    Status Keanggotaan
                </label>
                <select
                    id="status"
                    name="status"
                    class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                    <option value="all" @selected($status === 'all')>Semua Status</option>
                    <option value="active" @selected($status === 'active')>Aktif</option>
                    <option value="inactive" @selected($status === 'inactive')>Tidak Aktif</option>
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
                        href="{{ route('admin.members.index') }}"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            @if ($members->isEmpty())
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-medium text-slate-900">Tidak ada data anggota yang ditemukan.</p>
                    <p class="mt-1 text-sm text-slate-600">
                        @if ($search !== '' || $status !== 'all')
                            Coba ubah kata kunci pencarian atau filter status keanggotaan.
                        @else
                            Belum ada anggota yang terdaftar di organisasi.
                        @endif
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <tr>
                                <th scope="col" class="px-4 py-3">Nomor Anggota</th>
                                <th scope="col" class="px-4 py-3">Nama</th>
                                <th scope="col" class="px-4 py-3">Email</th>
                                <th scope="col" class="px-4 py-3">Status Keanggotaan</th>
                                <th scope="col" class="px-4 py-3">Status Akun</th>
                                <th scope="col" class="px-4 py-3">Tanggal Bergabung</th>
                                <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach ($members as $member)
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                        {{ $member->member_number }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-900">
                                        {{ $member->user->name }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $member->user->email }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if ($member->membership_status === 'active')
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                Tidak Aktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if ($member->user->is_active)
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                                Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $member->joined_at->format('d M Y') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-3">
                                            <a
                                                href="{{ route('admin.members.show', $member) }}"
                                                class="font-medium text-slate-900 underline underline-offset-4 hover:text-slate-700"
                                            >
                                                Detail
                                            </a>
                                            <a
                                                href="{{ route('admin.members.edit', $member) }}"
                                                class="font-medium text-slate-700 underline underline-offset-4 hover:text-slate-900"
                                            >
                                                Edit
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($members->hasPages())
            <div>
                {{ $members->links() }}
            </div>
        @endif
    </div>
@endsection
