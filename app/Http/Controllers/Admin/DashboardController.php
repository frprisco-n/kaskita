<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $memberStats = DB::table('members')
            ->join('users', 'users.id', '=', 'members.user_id')
            ->where('users.role', 'member')
            ->selectRaw('COUNT(members.id) as total_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN members.membership_status = 'active' THEN 1 ELSE 0 END), 0) as active_count")
            ->first();

        $activeBillsCount = Bill::query()
            ->where('status', 'published')
            ->count();

        $unpaidObligationStats = DB::table('bill_members')
            ->join('bills', 'bills.id', '=', 'bill_members.bill_id')
            ->where('bills.status', 'published')
            ->where('bill_members.status', 'unpaid')
            ->selectRaw('COUNT(bill_members.id) as unpaid_count')
            ->selectRaw('CAST(COALESCE(SUM(bills.amount), 0) AS DECIMAL(16,2)) as unpaid_amount')
            ->first();

        $paymentStats = DB::table('payments')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'verified' THEN 1 ELSE 0 END), 0) as verified_count")
            ->selectRaw("CAST(COALESCE(SUM(CASE WHEN status = 'verified' THEN amount ELSE 0 END), 0) AS DECIMAL(16,2)) as verified_income")
            ->first();

        $recentPendingPayments = Payment::query()
            ->with([
                'billMember.bill:id,title',
                'billMember.member:id,user_id,member_number,membership_status',
                'billMember.member.user:id,name',
            ])
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $summary = [
            'active_members_count' => (int) ($memberStats->active_count ?? 0),
            'total_members_count' => (int) ($memberStats->total_count ?? 0),
            'active_bills_count' => $activeBillsCount,
            'unpaid_obligations_count' => (int) ($unpaidObligationStats->unpaid_count ?? 0),
            'unpaid_obligations_amount' => (string) ($unpaidObligationStats->unpaid_amount ?? '0.00'),
            'pending_payments_count' => (int) ($paymentStats->pending_count ?? 0),
            'verified_payments_count' => (int) ($paymentStats->verified_count ?? 0),
            'verified_income_amount' => (string) ($paymentStats->verified_income ?? '0.00'),
        ];

        return view('admin.dashboard', [
            'summary' => $summary,
            'recentPendingPayments' => $recentPendingPayments,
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
