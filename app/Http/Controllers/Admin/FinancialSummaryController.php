<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FinancialSummaryController extends Controller
{
    public function index(): View
    {
        $obligationTotals = DB::table('bill_members')
            ->join('bills', 'bills.id', '=', 'bill_members.bill_id')
            ->where('bills.status', 'published')
            ->whereIn('bill_members.status', ['unpaid', 'paid'])
            ->selectRaw('CAST(COALESCE(SUM(bills.amount), 0) AS DECIMAL(16,2)) as total_target_amount')
            ->selectRaw("CAST(COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' THEN bills.amount ELSE 0 END), 0) AS DECIMAL(16,2)) as total_unpaid_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'unpaid' THEN 1 ELSE 0 END), 0) as unpaid_obligations_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN bill_members.status = 'paid' THEN 1 ELSE 0 END), 0) as paid_obligations_count")
            ->first();

        $verifiedIncomeTotals = DB::table('payments')
            ->where('status', 'verified')
            ->selectRaw('COUNT(*) as verified_payments_count')
            ->selectRaw('CAST(COALESCE(SUM(amount), 0) AS DECIMAL(16,2)) as total_verified_income')
            ->first();

        $obligationsPerBill = DB::table('bill_members')
            ->whereIn('status', ['unpaid', 'paid'])
            ->groupBy('bill_id')
            ->select('bill_id')
            ->selectRaw('COUNT(*) as recipients_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END), 0) as unpaid_count");

        $verifiedPaymentsPerBill = DB::table('payments')
            ->join('bill_members', 'bill_members.id', '=', 'payments.bill_member_id')
            ->where('payments.status', 'verified')
            ->groupBy('bill_members.bill_id')
            ->select('bill_members.bill_id')
            ->selectRaw('CAST(COALESCE(SUM(payments.amount), 0) AS DECIMAL(16,2)) as verified_income');

        $bills = Bill::query()
            ->where('bills.status', 'published')
            ->leftJoinSub($obligationsPerBill, 'obligations', function ($join): void {
                $join->on('obligations.bill_id', '=', 'bills.id');
            })
            ->leftJoinSub($verifiedPaymentsPerBill, 'verified_payments', function ($join): void {
                $join->on('verified_payments.bill_id', '=', 'bills.id');
            })
            ->select('bills.*')
            ->selectRaw('COALESCE(obligations.recipients_count, 0) as recipients_count')
            ->selectRaw('COALESCE(obligations.paid_count, 0) as paid_count')
            ->selectRaw('COALESCE(obligations.unpaid_count, 0) as unpaid_count')
            ->selectRaw('CAST(COALESCE(obligations.recipients_count, 0) * bills.amount AS DECIMAL(16,2)) as target_amount')
            ->selectRaw('CAST(COALESCE(verified_payments.verified_income, 0) AS DECIMAL(16,2)) as verified_income')
            ->selectRaw('CAST(COALESCE(obligations.unpaid_count, 0) * bills.amount AS DECIMAL(16,2)) as unpaid_amount')
            ->orderByDesc('bills.due_date')
            ->orderByDesc('bills.id')
            ->paginate(10);

        $summary = [
            'total_target_amount' => (string) ($obligationTotals->total_target_amount ?? '0.00'),
            'total_verified_income' => (string) ($verifiedIncomeTotals->total_verified_income ?? '0.00'),
            'verified_payments_count' => (int) ($verifiedIncomeTotals->verified_payments_count ?? 0),
            'total_unpaid_amount' => (string) ($obligationTotals->total_unpaid_amount ?? '0.00'),
            'unpaid_obligations_count' => (int) ($obligationTotals->unpaid_obligations_count ?? 0),
            'paid_obligations_count' => (int) ($obligationTotals->paid_obligations_count ?? 0),
        ];

        return view('admin.financial-summary.index', [
            'summary' => $summary,
            'bills' => $bills,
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
