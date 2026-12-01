<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBillRequest;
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

        return view('admin.bills.show', [
            'bill' => $bill,
            'billMembers' => $billMembers,
            'summary' => $summary,
        ]);
    }
}
