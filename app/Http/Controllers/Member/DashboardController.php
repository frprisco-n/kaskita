<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\BillMember;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $member = $request->user()?->member;
        $today = today();
        $dueSoonLimit = $today->copy()->addDays(7);

        $summary = [
            'unpaid_obligations_count' => 0,
            'unpaid_obligations_amount' => '0.00',
            'overdue_obligations_count' => 0,
            'due_soon_obligations_count' => 0,
            'pending_payments_count' => 0,
            'paid_obligations_count' => 0,
            'verified_paid_amount' => '0.00',
        ];

        if ($member === null) {
            return view('member.dashboard', [
                'memberProfileStatus' => 'missing',
                'summary' => $summary,
                'priorityBills' => collect(),
                'recentPayments' => collect(),
                'today' => $today,
                'dueSoonLimit' => $dueSoonLimit,
                'formatRupiah' => $this->formatRupiah(...),
            ]);
        }

        if ($member->membership_status !== 'active') {
            return view('member.dashboard', [
                'memberProfileStatus' => 'inactive',
                'summary' => $summary,
                'priorityBills' => collect(),
                'recentPayments' => collect(),
                'today' => $today,
                'dueSoonLimit' => $dueSoonLimit,
                'formatRupiah' => $this->formatRupiah(...),
            ]);
        }

        $todayDate = $today->toDateString();
        $dueSoonLimitDate = $dueSoonLimit->toDateString();

        $obligationStats = DB::table('bill_members')
            ->join('bills', 'bills.id', '=', 'bill_members.bill_id')
            ->where('bill_members.member_id', $member->id)
            ->where('bills.status', 'published')
            ->whereIn('bill_members.status', ['unpaid', 'paid'])
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' THEN 1 ELSE 0 END), 0) as unpaid_count")
            ->selectRaw("CAST(COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' THEN bills.amount ELSE 0 END), 0) AS DECIMAL(16,2)) as unpaid_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' AND bills.due_date < ? THEN 1 ELSE 0 END), 0) as overdue_count", [$todayDate])
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' AND bills.due_date >= ? AND bills.due_date <= ? THEN 1 ELSE 0 END), 0) as due_soon_count", [$todayDate, $dueSoonLimitDate])
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'paid' THEN 1 ELSE 0 END), 0) as paid_count")
            ->first();

        $paymentStats = DB::table('payments')
            ->join('bill_members', 'bill_members.id', '=', 'payments.bill_member_id')
            ->join('bills', 'bills.id', '=', 'bill_members.bill_id')
            ->where('bill_members.member_id', $member->id)
            ->where('bills.status', 'published')
            ->selectRaw("COALESCE(SUM(CASE WHEN payments.status = 'pending' THEN 1 ELSE 0 END), 0) as pending_count")
            ->selectRaw("CAST(COALESCE(SUM(CASE WHEN payments.status = 'verified' THEN payments.amount ELSE 0 END), 0) AS DECIMAL(16,2)) as verified_paid_amount")
            ->first();

        $priorityBills = BillMember::query()
            ->with([
                'bill:id,title,amount,due_date,status',
                'latestPayment',
            ])
            ->join('bills', 'bills.id', '=', 'bill_members.bill_id')
            ->where('bill_members.member_id', $member->id)
            ->where('bill_members.status', 'unpaid')
            ->where('bills.status', 'published')
            ->select('bill_members.*')
            ->orderBy('bills.due_date')
            ->orderBy('bill_members.id')
            ->limit(5)
            ->get();

        $recentPayments = Payment::query()
            ->with(['billMember.bill:id,title'])
            ->whereHas('billMember', function ($billMemberQuery) use ($member): void {
                $billMemberQuery
                    ->where('member_id', $member->id)
                    ->whereHas('bill', function ($billQuery): void {
                        $billQuery->where('status', 'published');
                    });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $summary = [
            'unpaid_obligations_count' => (int) ($obligationStats->unpaid_count ?? 0),
            'unpaid_obligations_amount' => (string) ($obligationStats->unpaid_amount ?? '0.00'),
            'overdue_obligations_count' => (int) ($obligationStats->overdue_count ?? 0),
            'due_soon_obligations_count' => (int) ($obligationStats->due_soon_count ?? 0),
            'pending_payments_count' => (int) ($paymentStats->pending_count ?? 0),
            'paid_obligations_count' => (int) ($obligationStats->paid_count ?? 0),
            'verified_paid_amount' => (string) ($paymentStats->verified_paid_amount ?? '0.00'),
        ];

        return view('member.dashboard', [
            'memberProfileStatus' => 'active',
            'summary' => $summary,
            'priorityBills' => $priorityBills,
            'recentPayments' => $recentPayments,
            'today' => $today,
            'dueSoonLimit' => $dueSoonLimit,
            'formatRupiah' => $this->formatRupiah(...),
        ]);
    }

    private function formatRupiah(string $decimalAmount): string
    {
        $normalized = trim($decimalAmount);
        $isNegative = str_starts_with($normalized, '-');

        if ($isNegative) {
            $normalized = substr($normalized, 1);
        }

        [$integerPart, $fractionPart] = array_pad(explode('.', $normalized, 2), 2, '00');
        $integerPart = ltrim($integerPart, '0');
        $integerPart = $integerPart === '' ? '0' : $integerPart;
        $fractionPart = str_pad(substr($fractionPart, 0, 2), 2, '0');

        $formattedInteger = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integerPart);
        $prefix = $isNegative ? '-Rp ' : 'Rp ';

        if ($fractionPart === '00') {
            return $prefix.$formattedInteger;
        }

        return $prefix.$formattedInteger.','.$fractionPart;
    }
}
