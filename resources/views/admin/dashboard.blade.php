@extends('layouts.admin')

@section('title', 'Dashboard Admin')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Dashboard Admin</h1>
            <p class="mt-1 text-sm text-slate-600">Selamat datang di KasKita, Admin!</p>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-base font-semibold text-slate-900">Manajemen Anggota</h2>
            <p class="mt-1 text-sm text-slate-600">
                Lihat daftar anggota organisasi beserta status keanggotaan dan akun mereka.
            </p>
            <div class="mt-4">
                <a
                    href="{{ route('admin.members.index') }}"
                    class="inline-flex items-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Lihat Daftar Anggota
                </a>
            </div>
        </div>
    </div>
@endsection
