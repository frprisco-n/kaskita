<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillController extends Controller
{
    public function index(Request $request): View
    {
        $member = $this->resolveActiveMember($request);

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, ['all', 'unpaid', 'paid'], true)
            ? $rawStatus
            : 'all';

        $billMembers = BillMember::query()
            ->with(['bill', 'latestPayment'])
            ->where('member_id', $member->id)
            ->whereHas('bill', function ($query): void {
                $query->where('status', 'published');
            })
            ->when($status !== 'all', function ($query) use ($status): void {
                $query->where('status', $status);
            })
            ->orderByDesc(
                Bill::select('due_date')
                    ->whereColumn('bills.id', 'bill_members.bill_id')
                    ->limit(1)
            )
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter([
                'status' => $status !== 'all' ? $status : null,
            ], fn (?string $value): bool => $value !== null));

        return view('member.bills.index', [
            'billMembers' => $billMembers,
            'status' => $status,
        ]);
    }

    public function show(Request $request, BillMember $billMember): View
    {
        $member = $this->resolveActiveMember($request);

        abort_unless($billMember->member_id === $member->id, 403);

        $billMember->load([
            'bill',
            'payments' => function ($query): void {
                $query->orderByDesc('created_at')
                    ->orderByDesc('id');
            },
        ]);

        abort_unless($billMember->bill !== null && $billMember->bill->status === 'published', 404);

        $payments = $billMember->payments;
        $latestPayment = $payments->first();
        $isOverdue = $billMember->status === 'unpaid' && $billMember->bill->due_date->isBefore(today());
        $hasPendingPayment = $payments->contains(
            fn (Payment $payment): bool => $payment->status === 'pending'
        );
        $canSubmitPayment = $billMember->status === 'unpaid' && ! $hasPendingPayment;

        return view('member.bills.show', [
            'billMember' => $billMember,
            'bill' => $billMember->bill,
            'payments' => $payments,
            'latestPayment' => $latestPayment,
            'isOverdue' => $isOverdue,
            'hasPendingPayment' => $hasPendingPayment,
            'canSubmitPayment' => $canSubmitPayment,
        ]);
    }

    private function resolveActiveMember(Request $request): Member
    {
        $member = $request->user()?->member;

        abort_unless($member !== null && $member->membership_status === 'active', 403);

        return $member;
    }
}
