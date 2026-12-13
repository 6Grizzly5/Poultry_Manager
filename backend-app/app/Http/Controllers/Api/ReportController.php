<?php
namespace App\Http\Controllers\Api;
use App\Jobs\BuildMonthlyReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
class ReportController
{
    /** POST : lance le calcul en différé (202). */
    public function request(Request $r): JsonResponse
    {
        $month = $r->validate(['month' => 'required|date_format:Y-m'])['month'];
        BuildMonthlyReport::dispatch((int) $r->attributes->get('farm_id'), $month);
        return response()->json(['message' => 'Rapport en cours de préparation.', 'month' => $month], 202);
    }
    /** GET : 200 si prêt, 202 sinon. */
    public function show(Request $r): JsonResponse
    {
        $month = $r->validate(['month' => 'required|date_format:Y-m'])['month'];
        $report = Cache::get(BuildMonthlyReport::key((int) $r->attributes->get('farm_id'), $month));
        return $report ? response()->json(['data' => $report]) : response()->json(['message' => "Rapport pas encore prêt. Relancez le calcul (POST) si besoin."], 202);
    }
}
