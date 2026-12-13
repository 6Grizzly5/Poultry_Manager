<?php
namespace App\Services;

use App\Models\Expense;
use App\Models\Revenue;

class FinanceService
{
    /** Totaux et répartition par catégorie sur une période (dates Y-m-d incluses). */
    public function summary(int $farmId, string $from, string $to): array
    {
        $rev = Revenue::where('exploitation_id', $farmId)->whereBetween('received_at', [$from, $to]);
        $exp = Expense::where('exploitation_id', $farmId)->whereBetween('spent_at', [$from, $to]);
        $revenues = (float) (clone $rev)->sum('amount');
        $expenses = (float) (clone $exp)->sum('amount');
        return [
            'from' => $from, 'to' => $to,
            'revenues' => $revenues, 'expenses' => $expenses, 'balance' => round($revenues - $expenses, 2),
            'revenues_by_category' => $rev->selectRaw('category, SUM(amount) as total')->groupBy('category')->pluck('total', 'category'),
            'expenses_by_category' => $exp->selectRaw('category, SUM(amount) as total')->groupBy('category')->pluck('total', 'category'),
        ];
    }

    public function balanceForMonth(int $farmId, ?string $month = null): float
    {
        $d = $month ? \Carbon\Carbon::createFromFormat('Y-m', $month) : now();
        return $this->summary($farmId, $d->copy()->startOfMonth()->toDateString(), $d->copy()->endOfMonth()->toDateString())['balance'];
    }
}
