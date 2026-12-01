<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillMember;
use Illuminate\Http\Request;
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
