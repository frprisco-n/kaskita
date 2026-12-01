@extends('layouts.admin')

@section('title', 'Edit Draft Tagihan')

@section('content')
    @php
        $rawSelected = old('_token') !== null ? old('member_ids', []) : $currentActiveRecipientIds;
        $selectedMemberIds = is_array($rawSelected)
            ? array_map('strval', array_filter($rawSelected, 'is_scalar'))
            : [];
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Edit Draft Tagihan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Perbarui informasi tagihan draft dan daftar anggota aktif yang menerima tagihan.
                </p>
            </div>

            <a
                href="{{ route('admin.bills.show', $bill) }}"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
            >
                Kembali ke Detail Tagihan
            </a>
        </div>

        <form
            method="POST"
            action="{{ route('admin.bills.update', $bill) }}"
            class="space-y-6 rounded-lg border border-slate-200 bg-white p-6"
        >
            @csrf
            @method('PUT')

            <div>
                <label for="title" class="block text-sm font-medium text-slate-700">
                    Judul Tagihan
                </label>
                <input
                    id="title"
                    type="text"
                    name="title"
                    value="{{ old('title', $bill->title) }}"
                    required
                    autofocus
                    maxlength="100"
                    placeholder="Contoh: Iuran Kas Mei 2026"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                >
                @error('title')
                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="description" class="block text-sm font-medium text-slate-700">
                    Deskripsi (Opsional)
                </label>
                <textarea
                    id="description"
                    name="description"
                    rows="3"
                    maxlength="2000"
                    placeholder="Keterangan tambahan mengenai tagihan iuran..."
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                >{{ old('description', $bill->description) }}</textarea>
                @error('description')
                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="amount" class="block text-sm font-medium text-slate-700">
                        Nominal (Rp)
                    </label>
                    <input
                        id="amount"
                        type="number"
                        name="amount"
                        value="{{ old('amount', $bill->amount) }}"
                        min="0.01"
                        step="0.01"
                        required
                        placeholder="Contoh: 50000"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                    >
                    @error('amount')
                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="due_date" class="block text-sm font-medium text-slate-700">
                        Tenggat Pembayaran
                    </label>
                    <input
                        id="due_date"
                        type="date"
                        name="due_date"
                        value="{{ old('due_date', $bill->due_date->toDateString()) }}"
                        min="{{ now()->toDateString() }}"
                        required
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                    >
                    @error('due_date')
                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="space-y-3 border-t border-slate-200 pt-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Penerima Tagihan (Anggota Aktif)</h2>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Hanya anggota aktif yang dapat dipilih sebagai penerima pada draft tagihan.
                        </p>
                    </div>

                    @if ($activeMembers->isNotEmpty())
                        <span
                            id="selected-recipients-count"
                            class="text-xs font-medium text-slate-600"
                            aria-live="polite"
                        >
                            {{ count($selectedMemberIds) }} / {{ $activeMembers->count() }} dipilih
                        </span>
                    @endif
                </div>

                @if ($inactiveRecipients->isNotEmpty())
                    <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <p class="font-medium">
                            Beberapa penerima sebelumnya kini berstatus tidak aktif dan akan dihapus dari draft saat perubahan disimpan:
                        </p>
                        <ul class="mt-1 list-disc pl-5 text-xs text-amber-800">
                            @foreach ($inactiveRecipients as $inactiveRecipient)
                                <li>
                                    {{ $inactiveRecipient->member?->member_number ?? '-' }} — {{ $inactiveRecipient->member?->user?->name ?? '-' }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($activeMembers->isEmpty())
                    <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-6 text-center">
                        <p class="text-sm font-medium text-slate-900">
                            Belum ada anggota aktif yang dapat dipilih sebagai penerima tagihan.
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            Tambahkan atau aktifkan minimal satu anggota terlebih dahulu sebelum menyimpan perubahan draft.
                        </p>
                        <div class="mt-4">
                            <a
                                href="{{ route('admin.members.index') }}"
                                class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100"
                            >
                                Lihat Daftar Anggota
                            </a>
                        </div>
                    </div>
                @else
                    <div class="rounded-md border border-slate-200">
                        <div class="border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                                <input
                                    id="select-all-members"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-slate-900"
                                >
                                <span>Pilih Semua Anggota Aktif</span>
                            </label>
                        </div>

                        <div class="max-h-72 divide-y divide-slate-200 overflow-y-auto">
                            @foreach ($activeMembers as $member)
                                <label class="flex cursor-pointer items-center justify-between gap-4 px-4 py-2.5 text-sm hover:bg-slate-50">
                                    <span class="flex items-center gap-3">
                                        <input
                                            type="checkbox"
                                            name="member_ids[]"
                                            value="{{ $member->id }}"
                                            @checked(in_array((string) $member->id, $selectedMemberIds, true))
                                            class="member-checkbox h-4 w-4 rounded border-slate-300 text-slate-900"
                                        >
                                        <span class="font-medium text-slate-900">{{ $member->user?->name ?? '-' }}</span>
                                    </span>
                                    <span class="whitespace-nowrap text-xs font-medium text-slate-600">
                                        {{ $member->member_number }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                @error('member_ids')
                    <p class="text-sm text-rose-600">{{ $message }}</p>
                @enderror
                @error('member_ids.*')
                    <p class="text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                <a
                    href="{{ route('admin.bills.show', $bill) }}"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    @disabled($activeMembers->isEmpty())
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-400"
                >
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    @if ($activeMembers->isNotEmpty())
        <script>
            (() => {
                const selectAll = document.getElementById('select-all-members');
                const checkboxes = Array.from(document.querySelectorAll('.member-checkbox'));
                const countLabel = document.getElementById('selected-recipients-count');

                if (!selectAll || checkboxes.length === 0) {
                    return;
                }

                const syncState = () => {
                    const checkedCount = checkboxes.filter((checkbox) => checkbox.checked).length;

                    selectAll.checked = checkedCount === checkboxes.length;
                    selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;

                    if (countLabel) {
                        countLabel.textContent = `${checkedCount} / ${checkboxes.length} dipilih`;
                    }
                };

                selectAll.addEventListener('change', () => {
                    checkboxes.forEach((checkbox) => {
                        checkbox.checked = selectAll.checked;
                    });
                    syncState();
                });

                checkboxes.forEach((checkbox) => {
                    checkbox.addEventListener('change', syncState);
                });

                syncState();
            })();
        </script>
    @endif
@endsection
