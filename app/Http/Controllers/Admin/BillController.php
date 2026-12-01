<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBillRequest;
use App\Http\Requests\Admin\UpdateBillRequest;
use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BillController extends Controller
{
    public function index(Request $request): View
    {
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'draft', 'published', 'cancelled'], true)
            ? $rawStatus
            : 'all';

        $escapedSearch = addcslashes($search, '%_\\');

        $bills = Bill::query()
            ->withCount([
                'billMembers',
                'billMembers as paid_bill_members_count' => function ($query): void {
                    $query->where('status', 'paid');
                },
            ])
            ->when($status !== 'all', function ($query) use ($status): void {
                $query->where('status', $status);
            })
            ->when($search !== '', function ($query) use ($escapedSearch): void {
                $query->where('title', 'like', "%{$escapedSearch}%");
            })
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== 'all' ? $status : null,
            ], fn (?string $value): bool => $value !== null));

        return view('admin.bills.index', [
            'bills' => $bills,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        $activeMembers = Member::query()
            ->with('user:id,name')
            ->where('membership_status', 'active')
            ->orderBy('member_number')
            ->get(['id', 'user_id', 'member_number']);

        return view('admin.bills.create', [
            'activeMembers' => $activeMembers,
        ]);
    }

    public function store(StoreBillRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $creatorId = (int) $request->user()->id;

        $bill = DB::transaction(function () use ($validated, $creatorId): Bill {
            $bill = new Bill;
            $bill->forceFill([
                'created_by' => $creatorId,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'amount' => $validated['amount'],
                'due_date' => $validated['due_date'],
                'status' => 'draft',
                'published_at' => null,
                'cancelled_at' => null,
            ])->save();

            foreach ($validated['member_ids'] as $memberId) {
                $billMember = new BillMember;
                $billMember->forceFill([
                    'bill_id' => $bill->id,
                    'member_id' => (int) $memberId,
                    'status' => 'unpaid',
                ])->save();
            }

            return $bill;
        });

        return redirect()
            ->route('admin.bills.show', $bill)
            ->with('status', 'Draft tagihan berhasil dibuat.');
    }

    public function show(Bill $bill): View
    {
        $bill->load([
            'creator:id,name',
            'billMembers.member.user:id,name',
        ]);

        $billMembers = $bill->billMembers
            ->sortBy(fn (BillMember $billMember): string => $billMember->member?->member_number ?? '')
            ->values();

        $summary = [
            'total' => $billMembers->count(),
            'paid' => $billMembers->where('status', 'paid')->count(),
            'unpaid' => $billMembers->where('status', 'unpaid')->count(),
            'cancelled' => $billMembers->where('status', 'cancelled')->count(),
        ];

        $hasInactiveRecipients = $billMembers->contains(
            fn (BillMember $billMember): bool => $billMember->member?->membership_status !== 'active'
        );
        $hasPastDueDate = $bill->due_date->isBefore(today());

        return view('admin.bills.show', [
            'bill' => $bill,
            'billMembers' => $billMembers,
            'summary' => $summary,
            'hasInactiveRecipients' => $hasInactiveRecipients,
            'hasPastDueDate' => $hasPastDueDate,
        ]);
    }

    public function edit(Bill $bill): View
    {
        abort_unless($bill->status === 'draft', 403);

        $bill->load(['billMembers.member.user:id,name']);

        $activeMembers = Member::query()
            ->with('user:id,name')
            ->where('membership_status', 'active')
            ->orderBy('member_number')
            ->get(['id', 'user_id', 'member_number']);

        $currentActiveRecipientIds = $bill->billMembers
            ->filter(fn (BillMember $billMember): bool => $billMember->member?->membership_status === 'active')
            ->pluck('member_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $inactiveRecipients = $bill->billMembers
            ->filter(fn (BillMember $billMember): bool => $billMember->member?->membership_status !== 'active')
            ->sortBy(fn (BillMember $billMember): string => $billMember->member?->member_number ?? '')
            ->values();

        return view('admin.bills.edit', [
            'bill' => $bill,
            'activeMembers' => $activeMembers,
            'currentActiveRecipientIds' => $currentActiveRecipientIds,
            'inactiveRecipients' => $inactiveRecipients,
        ]);
    }

    public function update(UpdateBillRequest $request, Bill $bill): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($bill, $validated): void {
            $lockedBill = Bill::query()
                ->whereKey($bill->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedBill->status === 'draft', 403);

            $existingBillMembers = $lockedBill->billMembers()
                ->lockForUpdate()
                ->get(['id', 'member_id', 'status']);

            if ($existingBillMembers->contains(fn (BillMember $billMember): bool => $billMember->status !== 'unpaid')) {
                abort(409, 'Draft tagihan memiliki status kewajiban anggota yang tidak valid untuk disinkronisasi.');
            }

            $lockedBill->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'amount' => $validated['amount'],
                'due_date' => $validated['due_date'],
            ]);

            $existingMemberIds = $existingBillMembers
                ->pluck('member_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $selectedMemberIds = array_map('intval', $validated['member_ids']);

            $toRemove = array_diff($existingMemberIds, $selectedMemberIds);
            $toAdd = array_diff($selectedMemberIds, $existingMemberIds);

            if ($toRemove !== []) {
                $lockedBill->billMembers()
                    ->whereIn('member_id', $toRemove)
                    ->delete();
            }

            foreach ($toAdd as $memberId) {
                $billMember = new BillMember;
                $billMember->forceFill([
                    'bill_id' => $lockedBill->id,
                    'member_id' => $memberId,
                    'status' => 'unpaid',
                ])->save();
            }
        });

        return redirect()
            ->route('admin.bills.show', $bill)
            ->with('status', 'Draft tagihan berhasil diperbarui.');
    }

    public function publish(Bill $bill): RedirectResponse
    {
        $errorMessage = DB::transaction(function () use ($bill): ?string {
            $lockedBill = Bill::query()
                ->whereKey($bill->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBill->status === 'published') {
                return 'Tagihan ini sudah dipublikasikan.';
            }

            if ($lockedBill->status !== 'draft') {
                return 'Hanya tagihan berstatus draft yang dapat dipublikasikan.';
            }

            $existingBillMembers = $lockedBill->billMembers()
                ->lockForUpdate()
                ->get(['id', 'member_id', 'status']);

            if ($existingBillMembers->isEmpty()) {
                return 'Tagihan draft harus memiliki minimal satu penerima sebelum dipublikasikan.';
            }

            if ($existingBillMembers->contains(fn (BillMember $billMember): bool => $billMember->status !== 'unpaid')) {
                abort(409, 'Draft tagihan memiliki status kewajiban anggota yang tidak valid untuk dipublikasikan.');
            }

            $hasInactiveRecipient = Member::query()
                ->whereIn('id', $existingBillMembers->pluck('member_id'))
                ->where('membership_status', '!=', 'active')
                ->lockForUpdate()
                ->exists();

            if ($hasInactiveRecipient) {
                return 'Tagihan draft masih memiliki penerima tidak aktif. Edit draft terlebih dahulu sebelum mempublikasikan.';
            }

            if ($lockedBill->due_date->isBefore(today())) {
                return 'Tenggat pembayaran sudah lewat. Edit draft terlebih dahulu untuk memperbarui tenggat pembayaran.';
            }

            $lockedBill->forceFill([
                'status' => 'published',
                'published_at' => now(),
            ])->save();

            return null;
        });

        if ($errorMessage !== null) {
            return redirect()
                ->route('admin.bills.show', $bill)
                ->with('error', $errorMessage);
        }

        return redirect()
            ->route('admin.bills.show', $bill)
            ->with('status', 'Tagihan berhasil dipublikasikan.');
    }
}
