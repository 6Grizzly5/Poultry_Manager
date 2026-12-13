<?php
namespace App\Http\Controllers\Api;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class FinanceController
{
    /** GET /finance/summary?from=Y-m-d&to=Y-m-d (par défaut : le mois en cours). */
    public function summary(Request $r, FinanceService $finance): JsonResponse
    {
        $v = $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        return response()->json(['data' => $finance->summary((int) $r->attributes->get('farm_id'),
            $v['from'] ?? now()->startOfMonth()->toDateString(), $v['to'] ?? now()->endOfMonth()->toDateString())]);
    }
}
